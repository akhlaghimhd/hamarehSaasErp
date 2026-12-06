<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductAttribute;
use App\Modules\ProductCatalog\Models\ProductAttributeValue;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait ProductAttributeServiceBodyC
{
    public function listComboExclusions(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        return ComboExclusionPolicy::listForTemplate($templateId);
    }

    /**
     * @param  list<array{value_ids: list<string>, note?: string|null}>  $rows
     */
    public function syncComboExclusions(string $templateId, array $rows): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        return ComboExclusionPolicy::syncTemplate($templateId, $rows);
    }

    public function deleteAttribute(string $attributeId): void
    {
        $attr = ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();
        if ($this->attributeUsedOnActiveVariant($attributeId, null)) {
            throw new \InvalidArgumentException('ویژگی روی واحد فروش فعال استفاده شده و قابل حذف نیست.');
        }
        DB::transaction(function () use ($attr, $attributeId) {
            ProductAttributeValue::where('product_attribute_id', $attributeId)->get()->each(
                function (ProductAttributeValue $v) {
                    $v->delete();
                }
            );
            $attr->delete();
        });
    }

    public function restoreAttribute(string $attributeId): ProductAttribute
    {
        $attr = ProductAttribute::onlyTrashed()->where('product_attribute_id', $attributeId)->firstOrFail();

        return DB::transaction(function () use ($attr, $attributeId) {
            $attr->restore();
            ProductAttributeValue::onlyTrashed()->where('product_attribute_id', $attributeId)->restore();

            return $attr->fresh();
        });
    }

    public function forceDeleteAttribute(string $attributeId): void
    {
        $attr = ProductAttribute::onlyTrashed()->where('product_attribute_id', $attributeId)->firstOrFail();
        DB::transaction(function () use ($attr, $attributeId) {
            ProductAttributeValue::withTrashed()->where('product_attribute_id', $attributeId)->forceDelete();
            $this->purgeOrphanVariantAttributeLinks($attributeId, null);
            $attr->forceDelete();
        });
    }

    public function deleteAttributeValue(string $attributeId, string $valueId): void
    {
        $val = ProductAttributeValue::where('product_attribute_id', $attributeId)
            ->where('product_attribute_value_id', $valueId)
            ->firstOrFail();
        if ($this->attributeUsedOnActiveVariant($attributeId, $valueId)) {
            throw new \InvalidArgumentException('مقدار ویژگی روی واحد فروش فعال استفاده شده و قابل حذف نیست.');
        }
        DB::transaction(function () use ($val) {
            $val->delete();
        });
    }

    private function attributeUsedOnActiveVariant(?string $attributeId, ?string $valueId): bool
    {
        if (! Schema::hasTable('product_variant_attribute_values')) {
            return false;
        }
        $q = DB::table('product_variant_attribute_values as pvav')
            ->join('product_variants as pv', 'pv.product_variant_id', '=', 'pvav.product_variant_id')
            ->whereNull('pv.deleted_at')
            ->where('pv.is_active', true);
        if ($attributeId) {
            $q->where('pvav.product_attribute_id', $attributeId);
        }
        if ($valueId) {
            $q->where('pvav.product_attribute_value_id', $valueId);
        }

        return $q->exists();
    }

    private function purgeOrphanVariantAttributeLinks(?string $attributeId, ?string $valueId): void
    {
        if (! Schema::hasTable('product_variant_attribute_values')) {
            return;
        }
        $q = DB::table('product_variant_attribute_values');
        if ($attributeId) {
            $q->where('product_attribute_id', $attributeId);
        }
        if ($valueId) {
            $q->where('product_attribute_value_id', $valueId);
        }
        $q->delete();
    }

    public function updateAttribute(string $attributeId, array $data): ProductAttribute
    {
        $attr = ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();
        $fill = [];
        foreach (['code', 'name', 'sort_order', 'is_active', 'is_required'] as $k) {
            if (array_key_exists($k, $data)) {
                $fill[$k] = $data[$k];
            }
        }
        if (array_key_exists('input_type', $data) || array_key_exists('display_type', $data)) {
            $t = $data['input_type'] ?? $data['display_type'];
            if (Schema::hasColumn('product_attributes', 'input_type')) {
                $fill['input_type'] = $t;
            }
            if (Schema::hasColumn('product_attributes', 'display_type')) {
                $fill['display_type'] = $t;
            }
        }
        if (array_key_exists('usage_kind', $data) || array_key_exists('is_variant', $data)) {
            $usage = isset($data['usage_kind']) ? strtolower((string) $data['usage_kind']) : null;
            $isVariant = array_key_exists('is_variant', $data) ? (bool) $data['is_variant'] : null;
            if ($usage !== null) {
                $isVariant = $usage !== 'spec';
            } elseif ($isVariant !== null) {
                $usage = $isVariant ? 'axis' : 'spec';
            }
            if ($usage !== null && Schema::hasColumn('product_attributes', 'usage_kind')) {
                $fill['usage_kind'] = $usage;
            }
            if ($isVariant !== null && Schema::hasColumn('product_attributes', 'is_variant')) {
                $fill['is_variant'] = $isVariant;
            }
        }
        $fill['row_version'] = ((int) ($attr->row_version ?? 1)) + 1;
        $attr->fill($fill);
        $attr->save();

        return $attr->fresh();
    }
}
