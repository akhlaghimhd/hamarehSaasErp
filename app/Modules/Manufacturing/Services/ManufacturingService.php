<?php

namespace App\Modules\Manufacturing\Services;

use App\Base\Context\TenantContext;
use App\Modules\Inventory\Models\InvLocation;
use App\Modules\Inventory\Models\InvMovement;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Manufacturing\Models\MfgBom;
use App\Modules\Manufacturing\Models\MfgBomComponent;
use App\Modules\Manufacturing\Models\MfgProductionOrder;
use App\Modules\Manufacturing\Models\MfgWorkCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManufacturingService
{
    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    public function createBom(array $data): MfgBom
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        if (empty($data['components']) || ! is_array($data['components'])) {
            throw new \InvalidArgumentException('BOM باید حداقل یک جزء داشته باشد.');
        }

        return DB::transaction(function () use ($tenantId, $data) {
            $bom = MfgBom::create([
                'bom_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'company_id' => $data['company_id'],
                'item_id' => $data['item_id'] ?? null,
                'finished_variant_id' => $data['finished_variant_id'],
                'version_code' => $data['version_code'],
                'title' => $data['title'] ?? ('BOM '.$data['version_code']),
                'is_active' => $data['is_active'] ?? true,
                'status' => (int) ($data['status'] ?? 1),
                'row_version' => 1,
            ]);

            foreach ($data['components'] as $c) {
                MfgBomComponent::create([
                    'bom_item_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'bom_id' => $bom->bom_id,
                    'material_item_id' => $c['material_item_id'] ?? null,
                    'component_variant_id' => $c['component_variant_id'],
                    'quantity' => $c['quantity'],
                    'uom_code' => $c['uom_code'] ?? null,
                    'scrap_percentage' => $c['scrap_percent'] ?? ($c['scrap_percentage'] ?? 0),
                    'row_version' => 1,
                ]);
            }

            return $bom->load('components');
        });
    }

    public function createWorkCenter(array $data): MfgWorkCenter
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        return MfgWorkCenter::create([
            'work_center_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'company_id' => $data['company_id'],
            'code' => $data['code'],
            'name' => $data['name'],
            'capacity_hours_per_day' => $data['capacity_hours_per_day'] ?? 8,
            'efficiency_percentage' => $data['efficiency_percentage'] ?? 100,
            'cost_per_hour' => $data['cost_per_hour'] ?? 0,
            'status' => 1,
            'is_active' => $data['is_active'] ?? true,
            'row_version' => 1,
        ]);
    }

    public function createProductionOrder(array $data): MfgProductionOrder
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        $bomId = $data['bom_id'] ?? null;
        if ($bomId) {
            MfgBom::where('bom_id', $bomId)->firstOrFail();
        }

        $orderNumber = $data['order_number'] ?? ('MO-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)));
        $start = $data['start_date'] ?? now()->toDateString();
        $due = $data['due_date'] ?? now()->addDays(7)->toDateString();

        return MfgProductionOrder::create([
            'production_order_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'company_id' => $data['company_id'],
            'order_number' => $orderNumber,
            'item_id' => $data['item_id'] ?? null,
            'finished_variant_id' => $data['finished_variant_id'],
            'bom_id' => $bomId,
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'planned_quantity' => $data['qty_planned'],
            'produced_quantity' => 0,
            'start_date' => $start,
            'due_date' => $due,
            'status' => MfgProductionOrder::STATUS_DRAFT,
            'source_document_type' => $data['source_document_type'] ?? null,
            'source_document_id' => $data['source_document_id'] ?? null,
            'row_version' => 1,
        ]);
    }

    public function releaseProductionOrder(string $id, array $options = []): MfgProductionOrder
    {
        return DB::transaction(function () use ($id, $options) {
            $order = MfgProductionOrder::where('production_order_id', $id)->lockForUpdate()->firstOrFail();

            if ((int) $order->status !== MfgProductionOrder::STATUS_DRAFT) {
                throw new \InvalidArgumentException('فقط سفارش پیش‌نویس قابل انتشار است.');
            }

            if (empty($order->bom_id)) {
                throw new \InvalidArgumentException('برای انتشار، BOM الزامی است.');
            }

            $warehouseId = $options['warehouse_id'] ?? $order->warehouse_id;
            if (empty($warehouseId)) {
                throw new \InvalidArgumentException('warehouse_id برای رزرو مواد الزامی است.');
            }

            $components = MfgBomComponent::where('bom_id', $order->bom_id)->get();
            $planned = (float) $order->planned_quantity;
            $lines = [];
            foreach ($components as $c) {
                if (empty($c->component_variant_id)) {
                    continue;
                }
                $scrap = (float) ($c->scrap_percentage ?? 0);
                $qty = (float) $c->quantity * $planned * (1 + $scrap / 100);
                $lines[] = [
                    'product_variant_id' => $c->component_variant_id,
                    'quantity' => $qty,
                    'line_id' => $c->bom_item_id,
                ];
            }

            if ($lines !== []) {
                $this->inventoryService->reserveForSalesOrder([
                    'company_id' => $order->company_id,
                    'warehouse_id' => $warehouseId,
                    'sales_order_id' => $order->production_order_id,
                    'lines' => $lines,
                ]);
            }

            $order->update([
                'status' => MfgProductionOrder::STATUS_RELEASED,
                'warehouse_id' => $warehouseId,
                'row_version' => ((int) ($order->row_version ?? 1)) + 1,
            ]);

            return $order->fresh();
        });
    }

    /**
     * Complete MO: consume reserved components; receipt finished_variant_id qty.
     *
     * @param  array{qty_completed?: float, location_id?: string}  $options
     */
    public function completeProductionOrder(string $id, array $options = []): MfgProductionOrder
    {
        return DB::transaction(function () use ($id, $options) {
            $order = MfgProductionOrder::where('production_order_id', $id)->lockForUpdate()->firstOrFail();

            $status = (int) $order->status;
            if ($status !== MfgProductionOrder::STATUS_RELEASED && $status !== MfgProductionOrder::STATUS_IN_PROGRESS) {
                throw new \InvalidArgumentException('فقط سفارش منتشرشده/در جریان قابل تکمیل است.');
            }

            if (empty($order->warehouse_id) || empty($order->finished_variant_id)) {
                throw new \InvalidArgumentException('warehouse_id و finished_variant_id الزامی است.');
            }

            $qty = isset($options['qty_completed'])
                ? (float) $options['qty_completed']
                : (float) $order->planned_quantity;

            if ($qty <= 0) {
                throw new \InvalidArgumentException('مقدار تکمیل باید مثبت باشد.');
            }

            $this->inventoryService->consumeReservationsForDocument(
                $order->production_order_id,
                (string) $order->company_id
            );

            $locationId = $options['location_id'] ?? null;
            if (! $locationId) {
                $locationId = InvLocation::where('warehouse_id', $order->warehouse_id)
                    ->orderBy('code')
                    ->value('location_id');
            }
            if (! $locationId) {
                throw new \InvalidArgumentException('موقعیت انبار برای ورود محصول نهایی الزامی است.');
            }

            $this->inventoryService->postMovement([
                'company_id' => $order->company_id,
                'movement_type' => InvMovement::TYPE_RECEIPT,
                'source_document_type' => 'production_order',
                'source_document_id' => $order->production_order_id,
                'notes' => 'FG '.$order->order_number,
                'lines' => [[
                    'product_variant_id' => $order->finished_variant_id,
                    'qty' => $qty,
                    'to_warehouse_id' => $order->warehouse_id,
                    'to_location_id' => $locationId,
                ]],
            ]);

            $order->update([
                'status' => MfgProductionOrder::STATUS_COMPLETED,
                'produced_quantity' => $qty,
                'row_version' => ((int) ($order->row_version ?? 1)) + 1,
            ]);

            return $order->fresh();
        });
    }
}
