<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductAttribute;
use App\Modules\ProductCatalog\Models\ProductAttributeValue;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductTemplateAttribute;
use App\Modules\ProductCatalog\Models\ProductTemplateAttributeValue;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\ProductCatalog\Models\ProductVariantAttributeValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ProductCatalog W1 — attributes, values, template matrix, variant generation.
 */
class ProductAttributeService
{
    public function listAttributes(bool $withValues = true, bool $onlyTrashed = false)
    {
        $q = ProductAttribute::query()->select([
            'product_attribute_id',
            'tenant_id',
            'code',
            'name',
            'display_type',
            'sort_order',
            'is_active',
            'row_version',
            'created_at',
            'updated_at',
            'deleted_at',
        ]);
        if ($onlyTrashed) {
            $q->onlyTrashed();
        }

        $q->orderByDesc('created_at')->orderBy('name');

        if ($withValues) {
            $q->with(['values' => function ($v) use ($onlyTrashed) {
                if ($onlyTrashed) {
                    $v->withTrashed();
                }
                $v->select([
                    'product_attribute_value_id',
                    'product_attribute_id',
                    'code',
                    'name',
                    'color_hex',
                    'sort_order',
                    'is_active',
                    'created_at',
                    'deleted_at',
                ]);
                $v->orderByDesc('created_at');
            }]);
        }

        return $q->get();
    }

    public function createAttribute(array $data): ProductAttribute
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        if (ProductAttribute::where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد ویژگی تکراری است.');
        }

        $nextSort = (int) (ProductAttribute::query()->max('sort_order') ?? 0) + 1;

        return ProductAttribute::create([
            'product_attribute_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'code' => $data['code'],
            'name' => $data['name'],
            'display_type' => $data['display_type'] ?? 'select',
            'sort_order' => (int) ($data['sort_order'] ?? $nextSort),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'row_version' => 1,
        ]);
    }

    public function createAttributeValue(string $attributeId, array $data): ProductAttributeValue
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();

        if (ProductAttributeValue::where('product_attribute_id', $attributeId)->where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد مقدار ویژگی تکراری است.');
        }

        $nextSort = (int) (ProductAttributeValue::where('product_attribute_id', $attributeId)->max('sort_order') ?? 0) + 1;

        return ProductAttributeValue::create([
            'product_attribute_value_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'product_attribute_id' => $attributeId,
            'code' => $data['code'],
            'name' => $data['name'],
            'color_hex' => $data['color_hex'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? $nextSort),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'row_version' => 1,
        ]);
    }

    public function getTemplateMatrix(string $templateId): array
    {
        $links = ProductTemplateAttribute::where('product_template_id', $templateId)
            ->orderBy('sequence')
            ->get();

        if ($links->isEmpty()) {
            return [];
        }

        $attrIds = $links->pluck('product_attribute_id')->unique()->values()->all();

        $attrs = ProductAttribute::query()
            ->whereIn('product_attribute_id', $attrIds)
            ->get(['product_attribute_id', 'code', 'name'])
            ->keyBy('product_attribute_id');

        $selectedByAttr = ProductTemplateAttributeValue::where('product_template_id', $templateId)
            ->get(['product_attribute_id', 'product_attribute_value_id'])
            ->groupBy('product_attribute_id');

        $valuesByAttr = ProductAttributeValue::query()
            ->whereIn('product_attribute_id', $attrIds)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get(['product_attribute_value_id', 'product_attribute_id', 'code', 'name', 'color_hex'])
            ->groupBy('product_attribute_id');

        return $links->map(function (ProductTemplateAttribute $link) use ($attrs, $selectedByAttr, $valuesByAttr) {
            $attr = $attrs->get($link->product_attribute_id);
            if (! $attr) {
                return null;
            }
            $selected = ($selectedByAttr->get($link->product_attribute_id) ?? collect())
                ->pluck('product_attribute_value_id')
                ->map(fn ($id) => (string) $id)
                ->all();
            $selectedSet = array_fill_keys($selected, true);

            $values = $valuesByAttr->get($attr->product_attribute_id) ?? collect();

            return [
                'product_attribute_id' => $attr->product_attribute_id,
                'code' => $attr->code,
                'name' => $attr->name,
                'selected_value_ids' => $selected,
                'values' => $values->map(function (ProductAttributeValue $v) use ($selectedSet) {
                    $vid = (string) $v->product_attribute_value_id;

                    return [
                        'product_attribute_value_id' => $v->product_attribute_value_id,
                        'code' => $v->code,
                        'name' => $v->name,
                        'color_hex' => $v->color_hex,
                        'selected' => isset($selectedSet[$vid]),
                    ];
                })->values()->all(),
            ];
        })->filter()->values()->all();
    }

    /**
     * @param  array<int, array{product_attribute_id: string, value_ids: string[]}>  $lines
     */
    public function setTemplateMatrix(string $templateId, array $lines): array
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        return DB::transaction(function () use ($tenantId, $templateId, $lines) {
            ProductTemplateAttribute::where('product_template_id', $templateId)->delete();
            ProductTemplateAttributeValue::where('product_template_id', $templateId)->delete();

            $seq = 0;
            foreach ($lines as $line) {
                $attrId = (string) ($line['product_attribute_id'] ?? '');
                if ($attrId === '') {
                    continue;
                }
                $seq++;
                ProductTemplateAttribute::create([
                    'product_template_attribute_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'product_attribute_id' => $attrId,
                    'sequence' => $seq,
                    'row_version' => 1,
                ]);
                foreach (($line['value_ids'] ?? []) as $vid) {
                    if (! $vid) {
                        continue;
                    }
                    ProductTemplateAttributeValue::create([
                        'product_template_attribute_value_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_template_id' => $templateId,
                        'product_attribute_id' => $attrId,
                        'product_attribute_value_id' => $vid,
                        'row_version' => 1,
                    ]);
                }
            }

            return $this->getTemplateMatrix($templateId);
        });
    }

    public function generateVariants(string $templateId): array
    {
        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();
        if (! $tenantId) {
            throw new \InvalidArgumentException('بافت tenant برای تولید واحد فروش تنظیم نشده است.');
        }

        $matrix = $this->getTemplateMatrix($templateId);
        $dims = [];
        foreach ($matrix as $line) {
            $selected = array_values(array_filter($line['values'] ?? [], fn ($v) => ! empty($v['selected'])));
            if (! $selected) {
                continue;
            }
            $dims[] = [
                'product_attribute_id' => $line['product_attribute_id'],
                'code' => $line['code'] ?? '',
                'values' => $selected,
            ];
        }
        if (! $dims) {
            return ['created' => 0, 'skipped' => 0, 'variants' => []];
        }

        // Cartesian product of selected values
        $combos = [[]];
        foreach ($dims as $dim) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($dim['values'] as $val) {
                    $next[] = array_merge($combo, [[
                        'product_attribute_id' => $dim['product_attribute_id'],
                        'product_attribute_value_id' => $val['product_attribute_value_id'],
                        'code' => $val['code'] ?? '',
                        'name' => $val['name'] ?? '',
                    ]]);
                }
            }
            $combos = $next;
        }

        return DB::transaction(function () use ($template, $tenantId, $combos, $templateId) {
            $created = 0;
            $skipped = 0;
            $out = [];

            foreach ($combos as $combo) {
                $codes = [];
                $names = [];
                foreach ($combo as $val) {
                    $codes[] = $val['code'] ?: substr((string) $val['product_attribute_value_id'], 0, 8);
                    $names[] = $val['name'] ?: $val['code'];
                }
                $baseSku = strtoupper(($template->code ?? 'SKU').'-'.implode('-', $codes));
                $baseSku = preg_replace('/[^A-Z0-9\-_]/', '', $baseSku) ?: ('SKU-'.Str::upper(Str::random(8)));
                $baseSku = substr($baseSku, 0, 64);
                $sku = $baseSku;

                $existingSameCombo = ProductVariant::query()
                    ->where('product_template_id', $templateId)
                    ->where('sku', $sku)
                    ->exists();
                if ($existingSameCombo) {
                    $skipped++;
                    continue;
                }

                if (ProductVariant::withTrashed()->where('sku', $sku)->exists()) {
                    $sku = substr($baseSku, 0, 56).'-'.Str::lower(Str::random(6));
                }

                $variantId = (string) Str::uuid();
                $variant = ProductVariant::create([
                    'product_variant_id' => $variantId,
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'sku' => $sku,
                    'barcode' => null,
                    'name_override' => mb_substr(implode(' / ', $names), 0, 200),
                    'is_active' => true,
                    'is_stockable' => (bool) ($template->is_stockable ?? true),
                    'requires_batch' => false,
                    'requires_serial' => false,
                    'row_version' => 1,
                ]);

                foreach ($combo as $val) {
                    ProductVariantAttributeValue::create([
                        'product_variant_attribute_value_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_variant_id' => $variant->product_variant_id,
                        'product_attribute_id' => $val['product_attribute_id'],
                        'product_attribute_value_id' => $val['product_attribute_value_id'],
                        'row_version' => 1,
                    ]);
                }
                $created++;
                $out[] = [
                    'product_variant_id' => $variant->product_variant_id,
                    'sku' => $variant->sku,
                    'name_override' => $variant->name_override,
                    'is_active' => $variant->is_active,
                ];
            }

            return [
                'created' => $created,
                'skipped' => $skipped,
                'variants' => $out,
            ];
        });
    }

    public function deleteAttribute(string $attributeId): void
    {
        $attr = ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();
        if ($this->attributeUsedOnActiveVariant($attributeId, null)) {
            throw new \InvalidArgumentException('این ویژگی در واحد فروش فعال استفاده شده و قابل حذف نیست.');
        }
        DB::transaction(function () use ($attr, $attributeId) {
            $this->purgeOrphanVariantAttributeLinks($attributeId, null);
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
            $attr->update(['row_version' => ((int) ($attr->row_version ?? 1)) + 1]);

            return $attr->fresh();
        });
    }

    public function forceDeleteAttribute(string $attributeId): void
    {
        $attr = ProductAttribute::withTrashed()->where('product_attribute_id', $attributeId)->firstOrFail();
        if ($this->attributeUsedOnActiveVariant($attributeId, null)) {
            throw new \InvalidArgumentException('این ویژگی در واحد فروش فعال استفاده شده و قابل حذف دائمی نیست.');
        }
        DB::transaction(function () use ($attr, $attributeId) {
            $this->purgeOrphanVariantAttributeLinks($attributeId, null);
            ProductAttributeValue::withTrashed()->where('product_attribute_id', $attributeId)->forceDelete();
            $attr->forceDelete();
        });
    }

    public function deleteAttributeValue(string $attributeId, string $valueId): void
    {
        $val = ProductAttributeValue::where('product_attribute_id', $attributeId)
            ->where('product_attribute_value_id', $valueId)
            ->firstOrFail();
        if ($this->attributeUsedOnActiveVariant($attributeId, $valueId)) {
            throw new \InvalidArgumentException('این مقدار ویژگی در واحد فروش فعال استفاده شده و قابل حذف نیست.');
        }
        DB::transaction(function () use ($val, $valueId) {
            $this->purgeOrphanVariantAttributeLinks(null, $valueId);
            $val->delete();
        });
    }

    private function attributeUsedOnActiveVariant(?string $attributeId, ?string $valueId): bool
    {
        $q = ProductVariantAttributeValue::query()
            ->join('product_variants', 'product_variants.product_variant_id', '=', 'product_variant_attribute_values.product_variant_id')
            ->whereNull('product_variants.deleted_at');
        if ($attributeId) {
            $q->where('product_variant_attribute_values.product_attribute_id', $attributeId);
        }
        if ($valueId) {
            $q->where('product_variant_attribute_values.product_attribute_value_id', $valueId);
        }

        return $q->exists();
    }

    private function purgeOrphanVariantAttributeLinks(?string $attributeId, ?string $valueId): void
    {
        $q = DB::table('product_variant_attribute_values');
        if ($attributeId) {
            $q->where('product_attribute_id', $attributeId);
        }
        if ($valueId) {
            $q->where('product_attribute_value_id', $valueId);
        }
        // Only purge links whose variant is soft-deleted
        $ids = $q->whereIn('product_variant_id', function ($sub) {
            $sub->select('product_variant_id')->from('product_variants')->whereNotNull('deleted_at');
        })->pluck('product_variant_attribute_value_id');
        if ($ids->isNotEmpty()) {
            DB::table('product_variant_attribute_values')->whereIn('product_variant_attribute_value_id', $ids)->delete();
        }
    }

    public function updateAttribute(string $attributeId, array $data): ProductAttribute
    {
        $attr = ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();
        $payload = [];
        if (array_key_exists('name', $data)) {
            $payload['name'] = $data['name'];
        }
        if (array_key_exists('display_type', $data)) {
            $payload['display_type'] = $data['display_type'];
        }
        if (array_key_exists('is_active', $data)) {
            $payload['is_active'] = (bool) $data['is_active'];
        }
        if (array_key_exists('sort_order', $data)) {
            $payload['sort_order'] = (int) $data['sort_order'];
        }
        if ($payload) {
            $payload['row_version'] = ((int) ($attr->row_version ?? 1)) + 1;
            $attr->update($payload);
        }

        return $attr->fresh();
    }
}
