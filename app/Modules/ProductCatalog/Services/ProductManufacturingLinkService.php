<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-D01 / D02 — Catalog-side read-only links to Manufacturing SoR.
 * No physical FK; schema-presence safe. Does not mutate MFG data.
 */
class ProductManufacturingLinkService
{
    /**
     * BOM versions linked to any variant of the template (finished_variant_id).
     *
     * @return list<array<string, mixed>>
     */
    public function listBomVersionsForTemplate(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        if (! Schema::hasTable('mfg_boms')) {
            return [];
        }

        $variantIds = ProductVariant::query()
            ->where('product_template_id', $templateId)
            ->pluck('product_variant_id')
            ->all();

        if ($variantIds === []) {
            return [];
        }

        $q = DB::table('mfg_boms')->whereNull('deleted_at');

        if (Schema::hasColumn('mfg_boms', 'finished_variant_id')) {
            $q->whereIn('finished_variant_id', $variantIds);
        } elseif (Schema::hasColumn('mfg_boms', 'item_id')) {
            // legacy: cannot reliably map without item bridge — return empty
            return [];
        } else {
            return [];
        }

        $cols = ['bom_id', 'version_code', 'title', 'is_active', 'status', 'created_at', 'updated_at'];
        if (Schema::hasColumn('mfg_boms', 'finished_variant_id')) {
            $cols[] = 'finished_variant_id';
        }
        if (Schema::hasColumn('mfg_boms', 'company_id')) {
            $cols[] = 'company_id';
        }

        return $q->orderByDesc('created_at')
            ->get($cols)
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * Component lines for one BOM (if mfg_bom_items or mfg_bom_components exists).
     *
     * @return list<array<string, mixed>>
     */
    public function listBomComponents(string $bomId): array
    {
        foreach (['mfg_bom_items', 'mfg_bom_components'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $fk = Schema::hasColumn($table, 'bom_id') ? 'bom_id' : null;
            if (! $fk) {
                continue;
            }

            $q = DB::table($table)->where($fk, $bomId);
            if (Schema::hasColumn($table, 'deleted_at')) {
                $q->whereNull('deleted_at');
            }

            return $q->orderBy('created_at')
                ->limit(500)
                ->get()
                ->map(fn ($r) => (array) $r)
                ->all();
        }

        return [];
    }

    /**
     * D02 lite — production orders for template variants + their routing steps (if tables exist).
     * Routing in this schema is on production_order, not static product master.
     *
     * @return list<array<string, mixed>>
     */
    public function listProductionOrdersWithRouting(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        if (! Schema::hasTable('mfg_production_orders')) {
            return [];
        }

        $variantIds = ProductVariant::query()
            ->where('product_template_id', $templateId)
            ->pluck('product_variant_id')
            ->all();

        if ($variantIds === []) {
            return [];
        }

        $variantCol = null;
        foreach (['product_variant_id', 'finished_variant_id', 'variant_id'] as $c) {
            if (Schema::hasColumn('mfg_production_orders', $c)) {
                $variantCol = $c;
                break;
            }
        }
        if (! $variantCol) {
            return [];
        }

        $ordersQ = DB::table('mfg_production_orders')->whereIn($variantCol, $variantIds);
        if (Schema::hasColumn('mfg_production_orders', 'deleted_at')) {
            $ordersQ->whereNull('deleted_at');
        }

        $orders = $ordersQ->orderByDesc('created_at')->limit(50)->get();

        $hasRouting = Schema::hasTable('mfg_production_routing');
        $out = [];
        foreach ($orders as $order) {
            $row = (array) $order;
            $row['routing'] = [];
            if ($hasRouting && isset($order->production_order_id)) {
                $rq = DB::table('mfg_production_routing')
                    ->where('production_order_id', $order->production_order_id);
                if (Schema::hasColumn('mfg_production_routing', 'deleted_at')) {
                    $rq->whereNull('deleted_at');
                }
                if (Schema::hasColumn('mfg_production_routing', 'operation_sequence')) {
                    $rq->orderBy('operation_sequence');
                }
                $row['routing'] = $rq->limit(100)->get()->map(fn ($r) => (array) $r)->all();
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Summary card for product detail UX.
     *
     * @return array{bom_count: int, active_bom_count: int, production_order_count: int, manufacturing_module_present: bool}
     */
    public function summaryForTemplate(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $boms = $this->listBomVersionsForTemplate($templateId);
        $active = array_values(array_filter($boms, static function ($b) {
            return (bool) ($b['is_active'] ?? false);
        }));
        $pos = $this->listProductionOrdersWithRouting($templateId);

        return [
            'bom_count' => count($boms),
            'active_bom_count' => count($active),
            'production_order_count' => count($pos),
            'manufacturing_module_present' => Schema::hasTable('mfg_boms'),
        ];
    }
}
