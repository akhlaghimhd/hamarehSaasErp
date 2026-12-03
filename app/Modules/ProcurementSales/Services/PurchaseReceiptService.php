<?php

namespace App\Modules\ProcurementSales\Services;

use App\Modules\Inventory\Models\InvLocation;
use App\Modules\Inventory\Models\InvMovement;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\ProcurementSales\DTOs\CreatePurchaseReceiptDTO;
use App\Modules\ProcurementSales\Events\PurchaseReceiptPostedV1;
use App\Modules\ProcurementSales\Models\PurchaseReceipt;
use App\Modules\ProcurementSales\Models\PurchaseReceiptItem;
use App\Modules\ProcurementSales\Support\OutboxPublisher;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Exception;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Purchase Receipt create + post.
 * On Post: Inventory goods receipt via service contract (Rule 2.5) + outbox event.
 */
class PurchaseReceiptService
{
    public const STATUS_DRAFT = 1;

    public const STATUS_VERIFIED = 2;

    public const STATUS_POSTED = 3;

    public const STATUS_CANCELLED = 0;

    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    public function createReceipt(CreatePurchaseReceiptDTO $dto): PurchaseReceipt
    {
        try {
            return DB::transaction(function () use ($dto) {
                $tenantId = Context::get('tenant_id');
                $userId = Context::get('user_id');

                if (! $tenantId) {
                    throw new Exception('Tenant Context is missing.');
                }

                if (count($dto->items) < 1) {
                    throw new Exception('رسید خرید باید حداقل یک سطر داشته باشد.');
                }

                $receiptNumber = 'PR-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));

                $receipt = PurchaseReceipt::create([
                    'tenant_id' => $tenantId,
                    'company_id' => $dto->companyId,
                    'receipt_number' => $receiptNumber,
                    'id_purchase_order_source' => $dto->purchaseOrderId,
                    'supplier_id' => $dto->supplierId,
                    'warehouse_id' => $dto->warehouseId,
                    'location_id' => $dto->locationId,
                    'receipt_date' => $dto->receiptDate,
                    'status' => self::STATUS_DRAFT,
                    'notes' => $dto->notes,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                    'row_version' => 1,
                ]);

                $lineNumber = 1;
                foreach ($dto->items as $itemDto) {
                    if (empty($itemDto->productVariantId) && empty($itemDto->itemId)) {
                        throw new ConflictHttpException('هر سطر باید product_variant_id یا item_id داشته باشد.');
                    }
                    $lineTotal = $itemDto->receivedQuantity * $itemDto->unitPrice;

                    PurchaseReceiptItem::create([
                        'tenant_id' => $tenantId,
                        'purchase_receipt_id' => $receipt->purchase_receipt_id,
                        'purchase_order_item_id' => $itemDto->purchaseOrderItemId,
                        'item_id' => $itemDto->itemId,
                        'product_variant_id' => $itemDto->productVariantId,
                        'ordered_quantity' => $itemDto->orderedQuantity,
                        'received_quantity' => $itemDto->receivedQuantity,
                        'unit_price' => $itemDto->unitPrice,
                        'total_price' => $lineTotal,
                        'uom_code' => $itemDto->uomCode,
                        'line_number' => $itemDto->lineNumber > 0 ? $itemDto->lineNumber : $lineNumber,
                        'notes' => $itemDto->notes,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                        'row_version' => 1,
                    ]);
                    $lineNumber++;
                }

                return $receipt->load('items');
            });
        } catch (Exception $e) {
            Log::error('Failed to create PurchaseReceipt: '.$e->getMessage());
            throw $e;
        }
    }

    public function postReceipt(string $purchaseReceiptId): PurchaseReceipt
    {
        try {
            return DB::transaction(function () use ($purchaseReceiptId) {
                $tenantId = Context::get('tenant_id');
                $userId = Context::get('user_id');

                if (! $tenantId) {
                    throw new Exception('Tenant Context is missing.');
                }

                $receipt = PurchaseReceipt::with('items')->find($purchaseReceiptId);
                if (! $receipt) {
                    throw new NotFoundHttpException('رسید خرید یافت نشد.');
                }

                if ((int) $receipt->status === self::STATUS_POSTED) {
                    throw new ConflictHttpException('رسید قبلاً ثبت قطعی شده است.');
                }

                if ((int) $receipt->status === self::STATUS_CANCELLED) {
                    throw new ConflictHttpException('رسید لغو‌شده قابل ثبت نیست.');
                }

                if ((int) $receipt->status !== self::STATUS_DRAFT && (int) $receipt->status !== self::STATUS_VERIFIED) {
                    throw new ConflictHttpException('فقط رسید پیش‌نویس یا تأییدشده قابل ثبت قطعی است.');
                }

                if ($receipt->items->isEmpty()) {
                    throw new ConflictHttpException('رسید بدون سطر قابل ثبت نیست.');
                }

                if (empty($receipt->warehouse_id)) {
                    throw new ConflictHttpException('warehouse_id قبل از ثبت قطعی الزامی است.');
                }

                $locationId = $receipt->location_id;
                if (! $locationId) {
                    $locationId = InvLocation::where('warehouse_id', $receipt->warehouse_id)
                        ->orderBy('code')
                        ->value('location_id');
                }
                if (! $locationId) {
                    throw new ConflictHttpException('برای ثبت موجودی، موقعیت انبار (location) الزامی است.');
                }

                $movementLines = [];
                foreach ($receipt->items as $item) {
                    if (empty($item->product_variant_id)) {
                        continue;
                    }
                    $movementLines[] = [
                        'product_variant_id' => $item->product_variant_id,
                        'qty' => (float) $item->received_quantity,
                        'to_warehouse_id' => $receipt->warehouse_id,
                        'to_location_id' => $locationId,
                    ];
                }

                if ($movementLines !== []) {
                    try {
                        $this->inventoryService->postMovement([
                            'company_id' => $receipt->company_id ?? (string) Str::uuid(),
                            'movement_type' => InvMovement::TYPE_RECEIPT,
                            'source_document_type' => 'purchase_receipt',
                            'source_document_id' => $receipt->purchase_receipt_id,
                            'notes' => 'PR '.$receipt->receipt_number,
                            'lines' => $movementLines,
                        ]);
                    } catch (\InvalidArgumentException $e) {
                        throw new ConflictHttpException($e->getMessage());
                    }
                }

                $receipt->update([
                    'status' => self::STATUS_POSTED,
                    'location_id' => $locationId,
                    'updated_by' => $userId,
                    'row_version' => ((int) ($receipt->row_version ?? 1)) + 1,
                ]);

                $lines = [];
                foreach ($receipt->items as $item) {
                    $lines[] = [
                        'item_id' => $item->item_id,
                        'product_variant_id' => $item->product_variant_id,
                        'quantity' => (string) $item->received_quantity,
                        'unit_price' => (string) $item->unit_price,
                        'line_number' => (int) $item->line_number,
                    ];
                }

                $event = new PurchaseReceiptPostedV1(
                    tenantId: $tenantId,
                    purchaseReceiptId: $receipt->purchase_receipt_id,
                    receiptNumber: $receipt->receipt_number,
                    supplierId: $receipt->supplier_id,
                    purchaseOrderId: $receipt->id_purchase_order_source,
                    receiptDate: $receipt->receipt_date?->toIso8601String() ?? (string) $receipt->receipt_date,
                    lines: $lines,
                );

                $payload = $event->toPayload();
                $payload['warehouse_id'] = $receipt->warehouse_id;
                $payload['location_id'] = $locationId;
                $payload['company_id'] = $receipt->company_id;

                OutboxPublisher::publish(
                    $tenantId,
                    'purchase_receipts',
                    $receipt->purchase_receipt_id,
                    PurchaseReceiptPostedV1::EVENT_TYPE,
                    $payload,
                );

                return $receipt->fresh(['items']);
            });
        } catch (Exception $e) {
            Log::error('Failed to post PurchaseReceipt: '.$e->getMessage());
            throw $e;
        }
    }

    public function getById(string $id): PurchaseReceipt
    {
        $receipt = PurchaseReceipt::with('items')->find($id);
        if (! $receipt) {
            throw new NotFoundHttpException('رسید خرید یافت نشد.');
        }

        return $receipt;
    }
}
