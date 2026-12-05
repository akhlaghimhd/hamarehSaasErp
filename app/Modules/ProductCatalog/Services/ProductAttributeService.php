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

        $attrs = ProductAttribute::whereIn('product_attribute_id', $attrIds)
            ->get()
            ->keyBy('product_attribute_id');

        $selectedByAttr = ProductTemplateAttributeValue::where('product_template_id', $templateId)
            ->get()
            ->groupBy('product_attribute_id');

        $valuesByAttr = ProductAttributeValue::whereIn('product_attribute_id', $attrIds)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get()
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

            $values = $valuesByAttr->get($attr->product_attribute_id) ?? collect();

            return [
                'product_attribute_id' => $attr->product_attribute_id,
                'code' => $attr->code,
                'name' => $attr->name,
                'selected_value_ids' => $selected,
                'values' => $values->map(function (ProductAttributeValue $v) use ($selected) {
                    return [
                        'product_attribute_value_id' => $v->product_attribute_value_id,
                        'code' => $v->code,
                        'name' => $v->name,
                        'color_hex' => $v->color_hex,
                        'selected' => in_array((string) $v->product_attribute_value_id, $selected, true),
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
                $attrId = $line['product_attribute_id'];
                ProductAttribute::where('product_attribute_id', $attrId)->firstOrFail();

                ProductTemplateAttribute::create([
                    'product_template_attribute_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'product_attribute_id' => $attrId,
                    'sequence' => $seq++,
                    'row_version' => 1,
                ]);

                foreach ($line['value_ids'] ?? [] as $valueId) {
                    ProductAttributeValue::where('product_attribute_value_id', $valueId)
                        ->where('product_attribute_id', $attrId)
                        ->firstOrFail();

                    ProductTemplateAttributeValue::create([
                        'product_template_attribute_value_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_template_id' => $templateId,
                        'product_attribute_id' => $attrId,
                        'product_attribute_value_id' => $valueId,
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
                'برای تولید خودکار واحد فروش، در ماتریس ویژگی حداقل یک ویژگی با مقدار انتخاب‌شده لازم است. '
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

        return DB::transaction(function () use ($template, $tenantId, $combos, $templateId) {
            $created = 0;
            $skipped = 0;
            $out = [];
            foreach ($combos as $combo) {
                $codes = array_map(fn ($v) => preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $v['code']) ?: 'X', $combo);
                $names = array_map(fn ($v) => $v['name'], $combo);
                $baseSku = substr(($template->code ?: 'SKU').'-'.implode('-', $codes), 0, 64);
                $sku = $baseSku;

                // اگر همین ترکیب قبلاً برای این قالب هست → رد کن
                $existingSameCombo = ProductVariant::query()
                    ->where('product_template_id', $templateId)
                    ->where('sku', $sku)
                    ->exists();
                if ($existingSameCombo) {
                    $skipped++;
                    continue;
                }

                // برخورد SKU در tenant (حتی soft-deleted) → پسوند یکتا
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

        $this->purgeOrphanVariantAttributeLinks($attributeId, null);

        if ($this->attributeUsedOnActiveVariant($attributeId, null)) {
            throw new \InvalidArgumentException('این ویژگی روی واحد فروش فعال استفاده شده و قابل حذف نیست.');
        }

        DB::transaction(function () use ($attr, $attributeId) {
            ProductTemplateAttributeValue::where('product_attribute_id', $attributeId)->get()->each(
                fn (ProductTemplateAttributeValue $row) => $row->delete()
            );
            ProductTemplateAttribute::where('product_attribute_id', $attributeId)->get()->each(
                fn (ProductTemplateAttribute $row) => $row->delete()
            );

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
        $attr = ProductAttribute::onlyTrashed()
            ->where('product_attribute_id', $attributeId)
            ->firstOrFail();

        return DB::transaction(function () use ($attr, $attributeId) {
            $attr->restore();
            ProductAttributeValue::onlyTrashed()
                ->where('product_attribute_id', $attributeId)
                ->get()
                ->each(fn (ProductAttributeValue $v) => $v->restore());

            return $attr->fresh(['values']);
        });
    }

    public function forceDeleteAttribute(string $attributeId): void
    {
        $attr = ProductAttribute::onlyTrashed()
            ->where('product_attribute_id', $attributeId)
            ->firstOrFail();

        $this->purgeOrphanVariantAttributeLinks($attributeId, null);

        if ($this->attributeUsedOnActiveVariant($attributeId, null)) {
            throw new \InvalidArgumentException('این ویژگی هنوز به واحد فروش فعال وصل است و حذف دائم ممکن نیست.');
        }

        DB::transaction(function () use ($attr, $attributeId) {
            ProductTemplateAttributeValue::withTrashed()
                ->where('product_attribute_id', $attributeId)
                ->forceDelete();
            ProductTemplateAttribute::withTrashed()
                ->where('product_attribute_id', $attributeId)
                ->forceDelete();
            ProductAttributeValue::withTrashed()
                ->where('product_attribute_id', $attributeId)
                ->forceDelete();
            $attr->forceDelete();
        });
    }

    public function deleteAttributeValue(string $attributeId, string $valueId): void
    {
        $val = ProductAttributeValue::where('product_attribute_id', $attributeId)
            ->where('product_attribute_value_id', $valueId)
            ->firstOrFail();

        $this->purgeOrphanVariantAttributeLinks(null, $valueId);

        if ($this->attributeUsedOnActiveVariant(null, $valueId)) {
            throw new \InvalidArgumentException('این مقدار روی واحد فروش فعال استفاده شده و قابل حذف نیست.');
        }

        DB::transaction(function () use ($val, $valueId) {
            ProductTemplateAttributeValue::withTrashed()
                ->where('product_attribute_value_id', $valueId)
                ->forceDelete();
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
            ->whereNull('pv.deleted_at');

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

        $q = DB::table('product_variant_attribute_values as pvav')
            ->join('product_variants as pv', 'pv.product_variant_id', '=', 'pvav.product_variant_id')
            ->whereNotNull('pv.deleted_at');

        if ($attributeId) {
            $q->where('pvav.product_attribute_id', $attributeId);
        }
        if ($valueId) {
            $q->where('pvav.product_attribute_value_id', $valueId);
        }

        $ids = $q->pluck('pvav.product_variant_attribute_value_id');
        if ($ids->isNotEmpty()) {
            DB::table('product_variant_attribute_values')->whereIn('product_variant_attribute_value_id', $ids)->delete();
        }
    }

    public function updateAttribute(string $attributeId, array $data): ProductAttribute
    {
        $attr = ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();
        $fill = array_intersect_key($data, array_flip(['name', 'code', 'display_type', 'sort_order', 'is_active']));
        if (isset($fill['code']) && $fill['code'] !== $attr->code) {
            if (ProductAttribute::where('code', $fill['code'])->where('product_attribute_id', '!=', $attributeId)->exists()) {
                throw new \InvalidArgumentException('کد ویژگی تکراری است.');
            }
        }
        $attr->fill($fill);
        $attr->row_version = ((int) ($attr->row_version ?? 1)) + 1;
        $attr->save();

        return $attr->fresh(['values']);
    }
}
