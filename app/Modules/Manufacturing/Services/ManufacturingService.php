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
                'finished_variant_id' => $data['finished_variant_id'],
                'version_code' => $data['version_code'],
                'is_active' => $data['is_active'] ?? true,
                'status' => (int) ($data['status'] ?? 1),
                'row_version' => 1,
            ]);

            $sort = 0;
            foreach ($data['components'] as $c) {
                MfgBomComponent::create([
                    'bom_component_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'bom_id' => $bom->bom_id,
                    'component_variant_id' => $c['component_variant_id'],
                    'quantity' => $c['quantity'],
                    'uom_code' => $c['uom_code'],
                    'scrap_percent' => $c['scrap_percent'] ?? 0,
                    'sort_order' => $c['sort_order'] ?? $sort++,
                    'created_at' => now(),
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

        return MfgProductionOrder::create([
            'production_order_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'company_id' => $data['company_id'],
            'order_number' => $orderNumber,
            'finished_variant_id' => $data['finished_variant_id'],
            'bom_id' => $bomId,
            'qty_planned' => $data['qty_planned'],
            'qty_completed' => 0,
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

        // W1: publish ProductionOrderReleased for Inventory reservation

        return $order->fresh();
    }
}
