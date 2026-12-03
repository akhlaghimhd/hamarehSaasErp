<?php

namespace App\Modules\ProcurementSales\Services;

use App\Modules\Inventory\Services\InventoryService;
use App\Modules\ProcurementSales\DTOs\CreateSalesOrderDTO;
use App\Modules\ProcurementSales\Events\SalesOrderConfirmedV1;
use App\Modules\ProcurementSales\Models\SalesOrder;
use App\Modules\ProcurementSales\Models\SalesOrderItem;
use App\Modules\ProcurementSales\Services\Concerns\SalesOrderWorkflowSupport;
use App\Modules\ProcurementSales\Support\OutboxPublisher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Exception;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * L6-PS-05 – Sales Order create (Draft) and confirm.
 * W0: company_id + product_variant_id on lines.
 * W1: in-memory Inventory reservation on confirm (Rule 2.5).
 */
class SalesOrderService
{
    use SalesOrderWorkflowSupport;

    public const STATUS_DRAFT = 1;

    public const STATUS_CONFIRMED = 2;

    public const STATUS_PROCESSING = 3;

    public const STATUS_DELIVERED = 4;

    public const STATUS_INVOICED = 5;

    public const STATUS_CANCELLED = 0;

    public const STATUS_PENDING_APPROVAL = 6;

    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    /**
 * @return Collection<int, SalesOrder>
 */
    public function listOrders(?string $companyId = null, int $limit = 50): Collection
    {
        $q = SalesOrder::query()
            ->with('items')
            ->orderByDesc('created_at')
            ->limit(max(1, min($limit, 200)));

        if ($companyId) {
            $q->where('company_id', $companyId);
        }

        return $q->get();
    }

    public function getById(string $id): SalesOrder
    {
        $order = SalesOrder::query()->with('items')->find($id);
        if (! $order) {
            throw new NotFoundHttpException('سفارش فروش یافت نشد.');
        }

        return $order;
    }

    public function createSalesOrder(CreateSalesOrderDTO $dto): SalesOrder
    {
        try {
            return DB::transaction(function () use ($dto) {
                $tenantId = Context::get('tenant_id');
                $userId = Context::get('user_id');

                if (! $tenantId) {
                    throw new Exception('Tenant Context is missing.');
                }

                if (empty($dto->items)) {
                    throw new ConflictHttpException('سفارش فروش باید حداقل یک سطر داشته باشد.');
                }

                $subtotal = 0.0;
                $taxTotal = 0.0;
                $discountTotal = 0.0;

                foreach ($dto->items as $item) {
                    if (empty($item->productVariantId) && empty($item->itemId)) {
                        throw new ConflictHttpException('هر سطر باید product_variant_id یا item_id داشته باشد.');
                    }
                    $lineNet = ($item->quantity * $item->unitPrice) - $item->discountAmount;
                    $subtotal += $lineNet;
                    $taxTotal += $item->taxAmount;
                    $discountTotal += $item->discountAmount;
                }

                $total = $subtotal + $taxTotal;
                $orderNumber = 'SO-'.now()->format('Ymd').'-'.strtoupper(Str::random(5));

                $salesOrder = SalesOrder::create([
                    'tenant_id' => $tenantId,
                    'company_id' => $dto->companyId,
                    'order_number' => $orderNumber,
                    'customer_id' => $dto->customerId,
                    'order_date' => $dto->orderDate,
                    'delivery_date' => $dto->deliveryDate,
                    'subtotal_amount' => $subtotal,
                    'tax_amount' => $taxTotal,
                    'discount_amount' => $discountTotal,
                    'total_amount' => $total,
                    'status' => self::STATUS_DRAFT,
                    'currency_id' => $dto->currencyId,
                    'warehouse_id' => $dto->warehouseId,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                    'row_version' => 1,
                ]);

                $lineNumber = 1;
                foreach ($dto->items as $item) {
                    $lineNet = ($item->quantity * $item->unitPrice) - $item->discountAmount;
                    SalesOrderItem::create([
                        'tenant_id' => $tenantId,
                        'sales_order_id' => $salesOrder->sales_order_id,
                        'item_id' => $item->itemId,
                        'product_variant_id' => $item->productVariantId,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unitPrice,
                        'discount_amount' => $item->discountAmount,
                        'tax_amount' => $item->taxAmount,
                        'total_price' => $lineNet + $item->taxAmount,
                        'uom_code' => $item->uomCode,
                        'line_number' => $item->lineNumber ?: $lineNumber,
                        'description' => $item->description,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                        'row_version' => 1,
                    ]);
                    $lineNumber++;
                }

                return $salesOrder->load('items');
            });
        } catch (Exception $e) {
            Log::error('Failed to create SalesOrder: '.$e->getMessage());
            throw $e;
        }
    }

    public function confirm(string $id): SalesOrder
    {
        try {
            return DB::transaction(function () use ($id) {
                $tenantId = Context::get('tenant_id');
                $userId = Context::get('user_id');

                if (! $tenantId) {
                    throw new Exception('Tenant Context is missing.');
                }

                $order = SalesOrder::query()->lockForUpdate()->find($id);
                if (! $order) {
                    throw new NotFoundHttpException('سفارش فروش یافت نشد.');
                }

                $status = (int) $order->status;
                if ($status !== self::STATUS_DRAFT && $status !== self::STATUS_PENDING_APPROVAL) {
                    throw new ConflictHttpException('فقط سفارش پیش‌نویس یا در انتظار تأیید قابل تأیید است.');
                }

                if ($order->items()->count() === 0) {
                    throw new ConflictHttpException('سفارش بدون سطر قابل تأیید نیست.');
                }

                if (empty($order->warehouse_id)) {
                    throw new ConflictHttpException(
                        'قبل از تأیید، warehouse_id برای رزرو موجودی الزامی است.'
                    );
                }

                $order = $order->fresh(['items']);

                $reserveLines = [];
                foreach ($order->items as $item) {
                    $reserveLines[] = [
                        'product_variant_id' => $item->product_variant_id,
                        'item_id' => $item->item_id,
                        'quantity' => (float) $item->quantity,
                        'line_id' => $item->sales_order_item_id,
                    ];
                }

                try {
                    $this->inventoryService->reserveForSalesOrder([
                        'company_id' => $order->company_id,
                        'warehouse_id' => $order->warehouse_id,
                        'sales_order_id' => $order->sales_order_id,
                        'lines' => $reserveLines,
                    ]);
                } catch (\InvalidArgumentException $e) {
                    throw new ConflictHttpException($e->getMessage());
                }

                $order->update([
                    'status' => self::STATUS_CONFIRMED,
                    'updated_by' => $userId,
                    'row_version' => ((int) ($order->row_version ?? 1)) + 1,
                ]);

                $order = $order->fresh(['items']);

                $lines = [];
                foreach ($order->items as $item) {
                    $lines[] = [
                        'item_id' => $item->item_id,
                        'product_variant_id' => $item->product_variant_id,
                        'quantity' => (string) $item->quantity,
                        'line_number' => (int) $item->line_number,
                    ];
                }

                $event = new SalesOrderConfirmedV1(
                    tenantId: $tenantId,
                    salesOrderId: $order->sales_order_id,
                    orderNumber: $order->order_number,
                    customerId: $order->customer_id,
                    lines: $lines,
                );

                $payload = $event->toPayload();
                $payload['warehouse_id'] = $order->warehouse_id;
                $payload['company_id'] = $order->company_id;
                $payload['confirmed_by'] = $userId;

                OutboxPublisher::publish(
                    $tenantId,
                    'sales_orders',
                    $order->sales_order_id,
                    SalesOrderConfirmedV1::EVENT_TYPE,
                    $payload,
                );

                return $order;
            });
        } catch (Exception $e) {
            Log::error('Failed to confirm SalesOrder: '.$e->getMessage());
            throw $e;
        }
    }
}
