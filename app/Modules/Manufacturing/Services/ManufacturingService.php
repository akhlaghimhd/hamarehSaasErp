<?php

namespace App\Modules\Manufacturing\Services;

use App\Base\Context\TenantContext;
use App\Modules\Manufacturing\Models\MfgBom;
use App\Modules\Manufacturing\Models\MfgBomComponent;
use App\Modules\Manufacturing\Models\MfgProductionOrder;
use App\Modules\Manufacturing\Models\MfgWorkCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManufacturingService
{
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

        $orderNumber = $data['order_number'] ?? ('PO-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)));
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

    public function releaseProductionOrder(string $id): MfgProductionOrder
    {
        $order = MfgProductionOrder::where('production_order_id', $id)->firstOrFail();

        if ((int) $order->status !== MfgProductionOrder::STATUS_DRAFT) {
            throw new \InvalidArgumentException('فقط سفارش پیش‌نویس قابل انتشار است.');
        }

        if (empty($order->bom_id)) {
            throw new \InvalidArgumentException('برای انتشار، BOM الزامی است.');
        }

        $order->update([
            'status' => MfgProductionOrder::STATUS_RELEASED,
            'row_version' => ((int) ($order->row_version ?? 1)) + 1,
        ]);

        return $order->fresh();
    }
}
