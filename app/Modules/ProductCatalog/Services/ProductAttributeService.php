<?php

namespace App\Modules\ProductCatalog\Services;

// AttributeCombinationPolicy + ComboExclusionPolicy in same namespace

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
    /** Hard ceiling on cartesian product size (DoS / timeout guard). */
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

        return ProductAttribute::create([
            'product_attribute_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'code' => $data['code'],
            'name' => $data['name'],
            'input_type' => $data['input_type'] ?? 'select',
            'is_variant' => array_key_exists('is_variant', $data) ? (bool) $data['is_variant'] : true,
            'is_required' => array_key_exists('is_required', $data) ? (bool) $data['is_required'] : false,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'row_version' => 1,
        ]);
    }

    public function createAttributeValue(string $attributeId, array $data): ProductAttributeValue
    {
        ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();
        if (ProductAttributeValue::where('product_attribute_id', $attributeId)->where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد مقدار ویژگی تکراری است.');
        }

        return ProductAttributeValue::create([
            'product_attribute_value_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'product_attribute_id' => $attributeId,
            'code' => $data['code'],
            'name' => $data['name'],
            'hex_color' => $data['hex_color'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'row_version' => 1,
        ]);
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

            return [
                'product_attribute_id' => $link->product_attribute_id,
                'code' => $attr?->code,
                'name' => $attr?->name,
                'input_type' => $attr?->input_type,
                'is_variant' => (bool) ($attr?->is_variant ?? true),
                'sort_order' => (int) ($link->sequence ?? 0),
                'values' => $values->map(function (ProductAttributeValue $v) use ($selected) {
                    return [
                        'product_attribute_value_id' => $v->product_attribute_value_id,
                        'code' => $v->code,
                        'name' => $v->name,
                        'hex_color' => $v->hex_color,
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

    /**
     * @param  array{
     *   barcode_from_sku?: bool,
     *   min_order_qty?: float|int|null,
     *   order_multiple?: float|int|null,
     *   weight_net?: float|int|null,
     *   weight_gross?: float|int|null,
     *   weight_uom_code?: string|null
     * }  $options  PC-DEBT-B05 defaults applied to each generated variant
     */
    public function generateVariants(string $templateId, array $options = []): array
    {
        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();
        if (! $tenantId) {
            throw new \InvalidArgumentException('بافت tenant برای تولید واحد فروش تنظیم نشده است.');
        }

        $matrix = $this->getTemplateMatrix($templateId);
        $dims = [];
        foreach ($matrix as $line) {
            // B01-lite: only variant axes multiply SKUs
            if (array_key_exists('is_variant', $line) && ! (bool) $line['is_variant']) {
                continue;
            }
            $selected = array_values(array_filter($line['values'] ?? [], fn ($v) => ! empty($v['selected'])));
            if (count($selected) === 0) {
                continue;
            }
            $dims[] = [
                'attribute_id' => $line['product_attribute_id'],
                'values' => $selected,
            ];
        }
        if (count($dims) === 0) {
            throw new \InvalidArgumentException(
                'برای تولید خودکار واحد فروش، در ماتریس ویژگی حداقل یک ویژگی variant با مقدار انتخاب‌شده لازم است. '
                .'یا از «ثبت دستی» در تب واحدهای فروش استفاده کنید.'
            );
        }

        $combos = [[]];
        foreach ($dims as $dim) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($dim['values'] as $val) {
                    $next[] = array_merge($combo, [[
                        'product_attribute_id' => $dim['attribute_id'],
                        'product_attribute_value_id' => $val['product_attribute_value_id'],
                        'code' => $val['code'],
                        'name' => $val['name'],
                    ]]);
                }
            }
            $combos = $next;
            if (count($combos) > self::MAX_GENERATED_COMBOS) {
                throw new \InvalidArgumentException(
                    'تعداد ترکیب‌های ماتریس بیش از '.self::MAX_GENERATED_COMBOS.' است و قابل تولید یکجا نیست. '
                    .'مقادیر انتخاب‌شده را کاهش دهید یا واحدها را دستی بسازید.'
                );
            }
        }

        $barcodeFromSku = (bool) ($options['barcode_from_sku'] ?? false);
        $minOrder = array_key_exists('min_order_qty', $options) && $options['min_order_qty'] !== null
            ? (float) $options['min_order_qty'] : null;
        $orderMultiple = array_key_exists('order_multiple', $options) && $options['order_multiple'] !== null
            ? (float) $options['order_multiple'] : null;
        $weightNet = array_key_exists('weight_net', $options) && $options['weight_net'] !== null
            ? (float) $options['weight_net'] : null;
        $weightGross = array_key_exists('weight_gross', $options) && $options['weight_gross'] !== null
            ? (float) $options['weight_gross'] : null;
        $weightUom = isset($options['weight_uom_code']) && $options['weight_uom_code'] !== null && $options['weight_uom_code'] !== ''
            ? strtoupper(substr((string) $options['weight_uom_code'], 0, 16))
            : null;

        return DB::transaction(function () use (
            $template,
            $tenantId,
            $combos,
            $templateId,
            $barcodeFromSku,
            $minOrder,
            $orderMultiple,
            $weightNet,
            $weightGross,
            $weightUom
        ) {
            $created = 0;
            $skipped = 0;
            $out = [];
            foreach ($combos as $combo) {
                $codes = array_map(fn ($v) => preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $v['code']) ?: 'X', $combo);
                $names = array_map(fn ($v) => $v['name'], $combo);
                $baseSku = substr(($template->code ?: 'SKU').'-'.implode('-', $codes), 0, 64);
                $sku = $baseSku;

                $comboLines = array_map(static fn ($v) => [
                    'product_attribute_id' => $v['product_attribute_id'],
                    'product_attribute_value_id' => $v['product_attribute_value_id'],
                ], $combo);
                if (AttributeCombinationPolicy::existsOnTemplate($templateId, $comboLines)) {
                    $skipped++;
                    continue;
                }

                $valueIds = AttributeCombinationPolicy::normalizeValueIds($comboLines);
                if (ComboExclusionPolicy::isExcluded($templateId, $valueIds)) {
                    $skipped++;
                    continue;
                }

                if (ProductVariant::withTrashed()->where('sku', $sku)->exists()) {
                    $sku = substr($baseSku, 0, 56).'-'.Str::lower(Str::random(6));
                }

                $variantPayload = [
                    'product_variant_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'sku' => $sku,
                    'barcode' => $barcodeFromSku ? $sku : null,
                    'name_override' => mb_substr(implode(' / ', $names), 0, 200),
                    'is_active' => true,
                    'is_stockable' => (bool) ($template->is_stockable ?? true),
                    'requires_batch' => false,
                    'requires_serial' => false,
                    'row_version' => 1,
                ];
                if ($minOrder !== null) {
                    $variantPayload['min_order_qty'] = $minOrder;
                }
                if ($orderMultiple !== null) {
                    $variantPayload['order_multiple'] = $orderMultiple;
                }
                if ($weightNet !== null) {
                    $variantPayload['weight_net'] = $weightNet;
                }
                if ($weightGross !== null) {
                    $variantPayload['weight_gross'] = $weightGross;
                }
                if ($weightUom !== null) {
                    $variantPayload['weight_uom_code'] = $weightUom;
                }

                $variant = ProductVariant::create($variantPayload);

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
                    'barcode' => $variant->barcode,
                    'name_override' => $variant->name_override,
                    'is_active' => $variant->is_active,
                    'min_order_qty' => $variant->min_order_qty,
                    'weight_net' => $variant->weight_net,
                ];
            }

            return [
                'created' => $created,
                'skipped' => $skipped,
                'variants' => $out,
            ];
        });
    }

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
        if (! \Illuminate\Support\Facades\Schema::hasTable('product_variant_attribute_values')) {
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
        if (! \Illuminate\Support\Facades\Schema::hasTable('product_variant_attribute_values')) {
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
        if (isset($data['code']) && $data['code'] !== $attr->code) {
            if (ProductAttribute::where('code', $data['code'])->where('product_attribute_id', '!=', $attributeId)->exists()) {
                throw new \InvalidArgumentException('کد ویژگی تکراری است.');
            }
        }
        $attr->fill([
            'code' => $data['code'] ?? $attr->code,
            'name' => $data['name'] ?? $attr->name,
            'input_type' => $data['input_type'] ?? $attr->input_type,
            'is_variant' => array_key_exists('is_variant', $data) ? (bool) $data['is_variant'] : $attr->is_variant,
            'is_required' => array_key_exists('is_required', $data) ? (bool) $data['is_required'] : $attr->is_required,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $attr->is_active,
            'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $attr->sort_order,
            'row_version' => ((int) ($attr->row_version ?? 1)) + 1,
        ]);
        $attr->save();

        return $attr->fresh();
    }
}
