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
            'product_attribute_id' => $attributeId,
            'tenant_id' => $tenantId,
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
                $attrId = $line['product_attribute_id'] ?? null;
                if (! $attrId) {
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

    public function deleteAttribute(string $attributeId): void
    {
        $attr = ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();
        $attr->delete();
    }

    public function restoreAttribute(string $attributeId): ProductAttribute
    {
        $attr = ProductAttribute::onlyTrashed()->where('product_attribute_id', $attributeId)->firstOrFail();
        $attr->restore();
        $attr->update(['row_version' => ((int) ($attr->row_version ?? 1)) + 1]);

        return $attr->fresh();
    }

    public function forceDeleteAttribute(string $attributeId): void
    {
        $attr = ProductAttribute::withTrashed()->where('product_attribute_id', $attributeId)->firstOrFail();
        ProductAttributeValue::withTrashed()->where('product_attribute_id', $attributeId)->forceDelete();
        $attr->forceDelete();
    }

    public function deleteAttributeValue(string $attributeId, string $valueId): void
    {
        $val = ProductAttributeValue::where('product_attribute_id', $attributeId)
            ->where('product_attribute_value_id', $valueId)
            ->firstOrFail();
        $val->delete();
    }

    public function generateVariants(string $templateId): array
    {
        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $matrix = $this->getTemplateMatrix($templateId);
        $dims = [];
        foreach ($matrix as $line) {
            $ids = $line['selected_value_ids'] ?? [];
            if (! $ids) {
                continue;
            }
            $dims[] = [
                'product_attribute_id' => $line['product_attribute_id'],
                'value_ids' => $ids,
            ];
        }
        if (! $dims) {
            return ['created' => 0, 'skipped' => 0, 'variants' => []];
        }

        $combos = [[]];
        foreach ($dims as $dim) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($dim['value_ids'] as $vid) {
                    $next[] = $combo + [$dim['product_attribute_id'] => $vid];
                }
            }
            $combos = $next;
        }

        $created = 0;
        $skipped = 0;
        $variants = [];
        $tenantId = TenantContext::getInstance()->getTenantId();

        foreach ($combos as $combo) {
            $valueIds = array_values($combo);
            sort($valueIds);
            $exists = ProductVariant::where('product_template_id', $templateId)
                ->whereHas('attributeValues', function ($q) use ($valueIds) {
                    // simplified existence check handled below via fingerprint
                })
                ->count();

            $fingerprint = implode('|', $valueIds);
            $already = false;
            $existingVars = ProductVariant::where('product_template_id', $templateId)->get();
            foreach ($existingVars as $ev) {
                $evIds = ProductVariantAttributeValue::where('product_variant_id', $ev->product_variant_id)
                    ->pluck('product_attribute_value_id')
                    ->map(fn ($id) => (string) $id)
                    ->sort()
                    ->values()
                    ->all();
                if (implode('|', $evIds) === $fingerprint) {
                    $already = true;
                    break;
                }
            }
            if ($already) {
                $skipped++;
                continue;
            }

            $sku = ($template->code ?? 'SKU').'-'.substr(md5($fingerprint), 0, 8);
            $variant = ProductVariant::create([
                'product_variant_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_template_id' => $templateId,
                'sku' => $sku,
                'is_active' => true,
                'row_version' => 1,
            ]);
            foreach ($combo as $attrId => $vid) {
                ProductVariantAttributeValue::create([
                    'product_variant_attribute_value_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_variant_id' => $variant->product_variant_id,
                    'product_attribute_id' => $attrId,
                    'product_attribute_value_id' => $vid,
                    'row_version' => 1,
                ]);
            }
            $created++;
            $variants[] = $variant;
        }

        return ['created' => $created, 'skipped' => $skipped, 'variants' => $variants];
    }
}
