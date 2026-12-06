<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-E03 — Catalog-side read of price list lines / qty breaks for a product.
 * Pricing module remains SoR; this only aggregates for product UX.
 */
class ProductPricingLinkService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listPriceLinesForTemplate(string $templateId, ?string $companyId = null): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        if (! Schema::hasTable('price_list_items') || ! Schema::hasTable('price_lists')) {
            return [];
        }

        $variantIds = ProductVariant::query()
            ->where('product_template_id', $templateId)
            ->pluck('product_variant_id')
            ->all();

        if ($variantIds === []) {
            return [];
        }

        $q = DB::table('price_list_items as pli')
            ->join('price_lists as pl', 'pl.price_list_id', '=', 'pli.price_list_id')
            ->whereIn('pli.product_variant_id', $variantIds)
            ->whereNull('pli.deleted_at');

        if (Schema::hasColumn('price_lists', 'deleted_at')) {
            $q->whereNull('pl.deleted_at');
        }
        if ($companyId && Schema::hasColumn('price_lists', 'company_id')) {
            $q->where('pl.company_id', $companyId);
        }

        $q->orderBy('pli.product_variant_id')
            ->orderBy('pli.min_qty');

        return $q->limit(500)
            ->get([
                'pli.price_list_item_id',
                'pli.price_list_id',
                'pli.product_variant_id',
                'pli.uom_code',
                'pli.min_qty',
                'pli.unit_price',
                'pl.code as price_list_code',
                'pl.name as price_list_name',
                'pl.currency_code',
                'pl.company_id',
                'pl.is_default',
                'pl.status as price_list_status',
            ])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * Group qty-break tiers per variant within one price list.
     *
     * @return list<array{product_variant_id: string, price_list_id: string, currency_code: ?string, tiers: list<array{min_qty: mixed, unit_price: mixed, uom_code: mixed}>}>
     */
    public function quantityBreakMatrixForTemplate(string $templateId, ?string $companyId = null): array
    {
        $lines = $this->listPriceLinesForTemplate($templateId, $companyId);
        $groups = [];

        foreach ($lines as $line) {
            $key = ($line['product_variant_id'] ?? '').'|'.($line['price_list_id'] ?? '');
            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'product_variant_id' => $line['product_variant_id'] ?? null,
                    'price_list_id' => $line['price_list_id'] ?? null,
                    'price_list_code' => $line['price_list_code'] ?? null,
                    'currency_code' => $line['currency_code'] ?? null,
                    'company_id' => $line['company_id'] ?? null,
                    'tiers' => [],
                ];
            }
            $groups[$key]['tiers'][] = [
                'min_qty' => $line['min_qty'] ?? 1,
                'unit_price' => $line['unit_price'] ?? null,
                'uom_code' => $line['uom_code'] ?? null,
                'price_list_item_id' => $line['price_list_item_id'] ?? null,
            ];
        }

        return array_values($groups);
    }

    /**
     * @return array{line_count: int, variant_count: int, price_list_count: int, pricing_module_present: bool}
     */
    public function summaryForTemplate(string $templateId, ?string $companyId = null): array
    {
        $lines = $this->listPriceLinesForTemplate($templateId, $companyId);
        $variants = [];
        $lists = [];
        foreach ($lines as $line) {
            if (! empty($line['product_variant_id'])) {
                $variants[$line['product_variant_id']] = true;
            }
            if (! empty($line['price_list_id'])) {
                $lists[$line['price_list_id']] = true;
            }
        }

        return [
            'line_count' => count($lines),
            'variant_count' => count($variants),
            'price_list_count' => count($lists),
            'pricing_module_present' => Schema::hasTable('price_list_items'),
        ];
    }
}
