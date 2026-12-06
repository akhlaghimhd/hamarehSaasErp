<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait VariantAttributeSupport
{
    private static ?bool $hasVariantAttrTable = null;

    private function hasVariantAttributeValuesTable(): bool
    {
        if (self::$hasVariantAttrTable === null) {
            self::$hasVariantAttrTable = Schema::hasTable('product_variant_attribute_values');
        }

        return self::$hasVariantAttrTable;
    }

    private function syncVariantAttributeValues(ProductVariant $variant, array $lines): void
    {
        if (! $this->hasVariantAttributeValuesTable()) {
            return;
        }

        $tenantId = TenantContext::getInstance()->getTenantId();
        $variantId = $variant->product_variant_id;

        AttributeCombinationPolicy::assertUniqueOnTemplate(
            (string) $variant->product_template_id,
            $lines,
            (string) $variantId
        );

        DB::table('product_variant_attribute_values')->where('product_variant_id', $variantId)->delete();

        $seen = [];
        foreach ($lines as $line) {
            $attrId = $line['product_attribute_id'] ?? null;
            $valId = $line['product_attribute_value_id'] ?? null;
            if (! $attrId || ! $valId || isset($seen[$attrId])) {
                continue;
            }
            $seen[$attrId] = true;

            DB::table('product_variant_attribute_values')->insert([
                'product_variant_attribute_value_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_variant_id' => $variantId,
                'product_attribute_id' => $attrId,
                'product_attribute_value_id' => $valId,
                'created_at' => now(),
                'updated_at' => now(),
                'row_version' => 1,
            ]);
        }
    }

    private function attachVariantAttributeValues($items): void
    {
        if ($items->isEmpty()) {
            return;
        }
        if (! $this->hasVariantAttributeValuesTable()) {
            foreach ($items as $item) {
                $item->setAttribute('attribute_values', []);
            }

            return;
        }

        $ids = $items->pluck('product_variant_id')->all();
        $rows = DB::table('product_variant_attribute_values as pvav')
            ->leftJoin('product_attributes as pa', 'pa.product_attribute_id', '=', 'pvav.product_attribute_id')
            ->leftJoin('product_attribute_values as pav', 'pav.product_attribute_value_id', '=', 'pvav.product_attribute_value_id')
            ->whereIn('pvav.product_variant_id', $ids)
            ->select([
                'pvav.product_variant_id',
                'pvav.product_attribute_id',
                'pvav.product_attribute_value_id',
                'pa.name as attribute_name',
                'pa.code as attribute_code',
                'pav.name as value_name',
                'pav.code as value_code',
            ])
            ->get()
            ->groupBy('product_variant_id');

        foreach ($items as $item) {
            $group = $rows->get($item->product_variant_id) ?? collect();
            $item->setAttribute('attribute_values', $group->map(fn ($r) => [
                'product_attribute_id' => $r->product_attribute_id,
                'product_attribute_value_id' => $r->product_attribute_value_id,
                'attribute_name' => $r->attribute_name,
                'attribute_code' => $r->attribute_code,
                'value_name' => $r->value_name,
                'value_code' => $r->value_code,
            ])->values()->all());
        }
    }
}
