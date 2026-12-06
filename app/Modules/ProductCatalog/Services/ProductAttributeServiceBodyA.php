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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait ProductAttributeServiceBodyA
{
    private const MAX_GENERATED_COMBOS = 500;

    public function listAttributes(bool $withValues = true, bool $onlyTrashed = false)
    {
        $q = ProductAttribute::query();
        if ($onlyTrashed) {
            $q->onlyTrashed();
        }

        $q->orderByDesc('created_at')->orderBy('name');

        if ($withValues) {
            $q->with(['values' => function ($v) use ($onlyTrashed) {
                if ($onlyTrashed) {
                    $v->withTrashed();
                }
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

        $inputType = $data['input_type'] ?? $data['display_type'] ?? 'select';
        $usage = isset($data['usage_kind']) ? strtolower(trim((string) $data['usage_kind'])) : null;
        if ($usage !== null && ! in_array($usage, ['axis', 'spec'], true)) {
            throw new \InvalidArgumentException('usage_kind باید axis یا spec باشد.');
        }
        $isVariant = array_key_exists('is_variant', $data)
            ? (bool) $data['is_variant']
            : ($usage !== 'spec');
        if ($usage === null) {
            $usage = $isVariant ? 'axis' : 'spec';
        } else {
            $isVariant = $usage !== 'spec';
        }

        $payload = [
            'product_attribute_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'code' => $data['code'],
            'name' => $data['name'],
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'row_version' => 1,
        ];

        if (Schema::hasColumn('product_attributes', 'input_type')) {
            $payload['input_type'] = $inputType;
        }
        if (Schema::hasColumn('product_attributes', 'display_type')) {
            $payload['display_type'] = $inputType;
        }
        if (Schema::hasColumn('product_attributes', 'is_variant')) {
            $payload['is_variant'] = $isVariant;
        }
        if (Schema::hasColumn('product_attributes', 'usage_kind')) {
            $payload['usage_kind'] = $usage;
        }
        if (Schema::hasColumn('product_attributes', 'is_required')) {
            $payload['is_required'] = array_key_exists('is_required', $data) ? (bool) $data['is_required'] : false;
        }

        return ProductAttribute::create($payload);
    }

    public function createAttributeValue(string $attributeId, array $data): ProductAttributeValue
    {
        ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();
        if (ProductAttributeValue::where('product_attribute_id', $attributeId)->where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد مقدار ویژگی تکراری است.');
        }

        $payload = [
            'product_attribute_value_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'product_attribute_id' => $attributeId,
            'code' => $data['code'],
            'name' => $data['name'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'row_version' => 1,
        ];

        $hex = $data['hex_color'] ?? $data['color_hex'] ?? null;
        if (Schema::hasColumn('product_attribute_values', 'hex_color')) {
            $payload['hex_color'] = $hex;
        }
        if (Schema::hasColumn('product_attribute_values', 'color_hex')) {
            $payload['color_hex'] = $hex;
        }

        return ProductAttributeValue::create($payload);
    }

    public function getTemplateMatrix(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $links = ProductTemplateAttribute::where('product_template_id', $templateId)
            ->orderBy('sequence')
            ->get();

        $attrs = ProductAttribute::with('values')->get()->keyBy('product_attribute_id');
        $selectedByAttr = ProductTemplateAttributeValue::where('product_template_id', $templateId)
            ->get()
            ->groupBy('product_attribute_id');

        $valuesByAttr = [];
        foreach ($attrs as $attrId => $attr) {
            $valuesByAttr[$attrId] = $attr->values ?? collect();
        }

        return $links->map(function (ProductTemplateAttribute $link) use ($attrs, $selectedByAttr, $valuesByAttr) {
            $attr = $attrs->get($link->product_attribute_id);
            $selected = ($selectedByAttr->get($link->product_attribute_id) ?? collect())
                ->pluck('product_attribute_value_id')
                ->all();
            $values = $valuesByAttr[$link->product_attribute_id] ?? collect();
            $isVariant = (bool) ($attr?->is_variant ?? true);
            $usage = $attr?->usage_kind ?? ($isVariant ? 'axis' : 'spec');

            return [
                'product_attribute_id' => $link->product_attribute_id,
                'code' => $attr?->code,
                'name' => $attr?->name,
                'input_type' => $attr?->input_type ?? $attr?->display_type,
                'is_variant' => $isVariant,
                'usage_kind' => $usage,
                'sort_order' => (int) ($link->sequence ?? 0),
                'values' => $values->map(function (ProductAttributeValue $v) use ($selected) {
                    return [
                        'product_attribute_value_id' => $v->product_attribute_value_id,
                        'code' => $v->code,
                        'name' => $v->name,
                        'hex_color' => $v->hex_color ?? $v->color_hex ?? null,
                        'selected' => in_array($v->product_attribute_value_id, $selected, true),
                    ];
                })->values()->all(),
            ];
        })->values()->all();
    }

    public function setTemplateMatrix(string $templateId, array $lines): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();

        return DB::transaction(function () use ($tenantId, $templateId, $lines) {
            ProductTemplateAttribute::where('product_template_id', $templateId)->delete();
            ProductTemplateAttributeValue::where('product_template_id', $templateId)->delete();

            $sort = 0;
            foreach ($lines as $line) {
                $attrId = $line['product_attribute_id'] ?? null;
                if (! $attrId) {
                    continue;
                }
                ProductTemplateAttribute::create([
                    'product_template_attribute_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'product_attribute_id' => $attrId,
                    'sequence' => $sort++,
                    'row_version' => 1,
                ]);
                foreach ($line['value_ids'] ?? [] as $valId) {
                    ProductTemplateAttributeValue::create([
                        'product_template_attribute_value_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_template_id' => $templateId,
                        'product_attribute_id' => $attrId,
                        'product_attribute_value_id' => $valId,
                        'row_version' => 1,
                    ]);
                }
            }

            return $this->getTemplateMatrix($templateId);
        });
    }
}
