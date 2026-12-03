<?php

namespace App\Modules\ProcurementSales\Services;

use App\Modules\Inventory\Services\InventoryService;
use App\Modules\ProcurementSales\DTOs\CreateSalesDeliveryOrderDTO;
use App\Modules\ProcurementSales\Events\SalesDeliveryPostedV1;
use App\Modules\ProcurementSales\Models\SalesDeliveryOrder;
use App\Modules\ProcurementSales\Models\SalesDeliveryOrderItem;
use App\Modules\ProcurementSales\Models\SalesOrder;
use App\Modules\ProcurementSales\Support\OutboxPublisher;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Exception;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sales Delivery create + post.
 * On post: consume SO stock reservations (Rule 2.5) + outbox event.
 */
class SalesDeliveryOrderService
{
    public const STATUS_PREPARED = 1;

    public const STATUS_DISPATCHED = 2;

    public const STATUS_DELIVERED = 3;

    public const STATUS_CANCELLED = 0;

    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    public function createDeliveryOrder(CreateSalesDeliveryOrderDTO $dto): SalesDeliveryOrder
    {
        try {
            return DB::transaction(function () use ($dto) {
                $tenantId = Context::get('tenant_id');
                $userId = Context::get('user_id');

                if (! $tenantId) {
                    throw new Exception('Tenant Context is missing.');
                }

                if (empty($dto->items)) {
                    throw new ConflictHttpException('حواله باید حداقل یک سطر داشته باشد.');
                }

                if (empty($dto->warehouseId)) {
                    throw new ConflictHttpException('warehouse_id الزامی است.');
                }

                $deliveryNumber = 'SDO-'.now()->format('Ymd').'-'.strtoupper(Str::random(5));

                $delivery = SalesDeliveryOrder::create([
                    'tenant_id' => $tenantId,
                    'delivery_number' => $deliveryNumber,
                    'id_sales_order_source' => $dto->salesOrderId,
                    'customer_id' => $dto->customerId,
                    'warehouse_id' => $dto->warehouseId,
                    'shipping_date' => $dto->shippingDate,
                    'shipping_address' => $dto->shippingAddress,
                    'status' => self::STATUS_PREPARED,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                    'row_version' => 1,
                ]);

                $lineNumber = 1;
                foreach ($dto->items as $item) {
                    if ($item->deliveredQuantity <= 0) {
                        throw new ConflictHttpException('مقدار تحویل باید مثبت باشد.');
                    }

                    SalesDeliveryOrderItem::create([
                        'tenant_id' => $tenantId,
                        'delivery_order_id' => $delivery->delivery_order_id,
                        'sales_order_item_id' => $item->salesOrderItemId,
                        'item_id' => $item->itemId,
                        'product_variant_id' => $item->productVariantId ?? null,
                        'ordered_quantity' => $item->orderedQuantity,
                        'delivered_quantity' => $item->deliveredQuantity,
                        'unit_price' => $item->unitPrice,
                        'total_price' => $item->deliveredQuantity * $item->unitPrice,
                        'uom_code' => $item->uomCode,
                        'line_number' => $item->lineNumber ?: $lineNumber,
                        'notes' => $item->notes,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                        'row_version' => 1,
                    ]);
                    $lineNumber++;
                }

                return $delivery->load('items');
            });
        } catch (Exception $e) {
            Log::error('Failed to create SalesDeliveryOrder: '.$e->getMessage());
            throw $e;
        }
    }

    public function post(string $id): SalesDeliveryOrder
    {
        try {
            return DB::transaction(function () use ($id) {
                $tenantId = Context::get('tenant_id');
                $userId = Context::get('user_id');

                if (! $tenantId) {
                    throw new Exception('Tenant Context is missing.');
                }

                $delivery = SalesDeliveryOrder::with('items')->find($id);
                if (! $delivery) {
                    throw new NotFoundHttpException('حواله فروش یافت نشد.');
                }

                if ((int) $delivery->status !== self::STATUS_PREPARED) {
                    throw new ConflictHttpException('فقط حواله آماده‌شده قابل ثبت قطعی است.');
                }

                if ($delivery->items->isEmpty()) {
                    throw new ConflictHttpException('حواله بدون سطر قابل ثبت نیست.');
                }

                if (empty($delivery->warehouse_id)) {
                    throw new ConflictHttpException('warehouse_id قبل از ثبت قطعی الزامی است.');
                }

                $salesOrderId = $delivery->id_sales_order_source;
                $companyId = null;
                if ($salesOrderId) {
                    $so = SalesOrder::find($salesOrderId);
                    $companyId = $so?->company_id;
                }

                if ($salesOrderId && $companyId) {
                    try {
                        $this->inventoryService->consumeReservationsForDocument(
                            $salesOrderId,
                            (string) $companyId
                        );
                    } catch (\InvalidArgumentException $e) {
                        throw new ConflictHttpException($e->getMessage());
                    }
                }

                $delivery->update([
                    'status' => self::STATUS_DISPATCHED,
                    'updated_by' => $userId,
                    'row_version' => ((int) ($delivery->row_version ?? 1)) + 1,
                ]);

                if ($salesOrderId) {
                    SalesOrder::where('sales_order_id', $salesOrderId)
                        ->where('status', SalesOrderService::STATUS_CONFIRMED)
                        ->update([
                            'status' => SalesOrderService::STATUS_PROCESSING,
                            'row_version' => DB::raw('row_version + 1'),
                        ]);
                }

                $lines = [];
                foreach ($delivery->items as $item) {
                    $lines[] = [
                        'item_id' => $item->item_id,
                        'product_variant_id' => $item->product_variant_id ?? null,
                        'quantity' => (string) $item->delivered_quantity,
                        'unit_price' => (string) $item->unit_price,
                        'line_number' => (int) $item->line_number,
                    ];
                }

                $event = new SalesDeliveryPostedV1(
                    tenantId: $tenantId,
                    deliveryOrderId: $delivery->delivery_order_id,
                    deliveryNumber: $delivery->delivery_number,
                    customerId: $delivery->customer_id,
                    salesOrderId: $delivery->id_sales_order_source,
                    shippingDate: $delivery->shipping_date?->toIso8601String()
                        ?? (string) $delivery->shipping_date,
                    lines: $lines,
                );

                $payload = $event->toPayload();
                $payload['warehouse_id'] = $delivery->warehouse_id;
                $payload['posted_by'] = $userId;

                OutboxPublisher::publish(
                    $tenantId,
                    'sales_delivery_orders',
                    $delivery->delivery_order_id,
                    SalesDeliveryPostedV1::EVENT_TYPE,
                    $payload,
                );

                return $delivery->fresh(['items']);
            });
        } catch (Exception $e) {
            Log::error('Failed to post SalesDeliveryOrder: '.$e->getMessage());
            throw $e;
        }
    }

    public function getById(string $id): SalesDeliveryOrder
    {
        $delivery = SalesDeliveryOrder::with('items')->find($id);
        if (! $delivery) {
            throw new NotFoundHttpException('حواله فروش یافت نشد.');
        }

        return $delivery;
    }
}
