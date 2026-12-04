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
    public function listAttributes(bool $withValues = true)
    {
        $q = ProductAttribute::query()
            ->where('is_active', true)
            ->orderByDesc('created_at')
            ->orderBy('name');
        if ($withValues) {
            $q->with(['values' => fn ($v) => $v
                ->where('is_active', true)
                ->orderByDesc('created_at')]);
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

        return ProductAttributeValue::create([
            'product_attribute_value_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'product_attribute_id' => $attributeId,
            'code' => $data['code'],
            'name' => $data['name'],
            'color_hex' => $data['color_hex'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'row_version' => 1,
        ]);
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
                    $val = ProductAttributeValue::where('product_attribute_value_id', $valueId)
                        ->where('product_attribute_id', $attrId)
                        ->firstOrFail();

                    ProductTemplateAttributeValue::create([
                        'product_template_attribute_value_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_template_id' => $templateId,
                        'product_attribute_id' => $attrId,
                        'product_attribute_value_id' => $val->product_attribute_value_id,
                        'row_version' => 1,
                    ]);
                }
            }

            return $this->getTemplateMatrix($templateId);
        });
    }

    public function getTemplateMatrix(string $templateId): array
    {
        $links = ProductTemplateAttribute::where('product_template_id', $templateId)
            ->orderBy('sequence')
            ->get();

        if ($links->isEmpty()) {
            return [];
        }

        $selectedByAttr = ProductTemplateAttributeValue::where('product_template_id', $templateId)
            ->get()
            ->groupBy('product_attribute_id');

        return $links->map(function (ProductTemplateAttribute $link) use ($selectedByAttr) {
            $attr = ProductAttribute::where('product_attribute_id', $link->product_attribute_id)->first();
            if (! $attr) {
                return null;
            }
            $selected = ($selectedByAttr->get($link->product_attribute_id) ?? collect())
                ->pluck('product_attribute_value_id')
                ->map(fn ($id) => (string) $id)
                ->all();

            $values = ProductAttributeValue::where('product_attribute_id', $attr->product_attribute_id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('code')
                ->get();

            return [
                'product_attribute_id' => $attr->product_attribute_id,
                'code' => $attr->code,
                'name' => $attr->name,
                'selected_value_ids' => $selected,
                'values' => $values->map(fn ($v) => [
                    'product_attribute_value_id' => $v->product_attribute_value_id,
                    'code' => $v->code,
                    'name' => $v->name,
                    'color_hex' => $v->color_hex,
                    'selected' => in_array($v->product_attribute_value_id, $selected, true),
                ])->values()->all(),
            ];
        })->filter()->values()->all();
    }

    /**
     * @return array{created: int, skipped: int, variants: array}
     */
    public function generateVariants(string $templateId): array
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        $matrix = $this->getTemplateMatrix($templateId);
        if ($matrix === []) {
            throw new \InvalidArgumentException('ابتدا ویژگی و مقادیر را روی قالب تنظیم کنید.');
        }

        $valueSets = [];
        foreach ($matrix as $line) {
            $selected = array_values(array_filter(
                $line['values'] ?? [],
                fn ($v) => ! empty($v['selected'])
            ));
            if ($selected === []) {
                throw new \InvalidArgumentException('برای هر ویژگی حداقل یک مقدار انتخاب کنید: '.$line['name']);
            }
            $valueSets[] = array_map(fn ($v) => [
                'product_attribute_id' => $line['product_attribute_id'],
                'product_attribute_value_id' => $v['product_attribute_value_id'],
                'code' => $v['code'],
                'name' => $v['name'],
            ], $selected);
        }

        $combinations = $this->cartesian($valueSets);
        $created = 0;
        $skipped = 0;
        $out = [];

        return DB::transaction(function () use ($tenantId, $template, $combinations, &$created, &$skipped, &$out) {
            foreach ($combinations as $combo) {
                $codes = array_map(fn ($c) => $c['code'], $combo);
                $names = array_map(fn ($c) => $c['name'], $combo);
                $sku = strtoupper($template->code.'-'.implode('-', $codes));
                if (strlen($sku) > 80) {
                    $sku = strtoupper(substr($template->code, 0, 20).'-'.substr(md5(implode('|', $codes)), 0, 12));
                }

                $existing = ProductVariant::where('product_template_id', $template->product_template_id)
                    ->where('sku', $sku)
                    ->first();
                if ($existing || $this->combinationExists($template->product_template_id, $combo)) {
                    $skipped++;
                    continue;
                }

                $variant = ProductVariant::create([
                    'product_variant_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $template->product_template_id,
                    'sku' => $sku,
                    'name_override' => implode(' / ', $names),
                    'is_active' => true,
                    'requires_batch' => false,
                    'requires_serial' => false,
                    'row_version' => 1,
                ]);

                foreach ($combo as $c) {
                    ProductVariantAttributeValue::create([
                        'product_variant_attribute_value_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_variant_id' => $variant->product_variant_id,
                        'product_attribute_id' => $c['product_attribute_id'],
                        'product_attribute_value_id' => $c['product_attribute_value_id'],
                        'row_version' => 1,
                    ]);
                }

                $created++;
                $out[] = $variant;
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
            ProductTemplateAttributeValue::withTrashed()
                ->where('product_attribute_id', $attributeId)
                ->forceDelete();
            ProductTemplateAttribute::withTrashed()
                ->where('product_attribute_id', $attributeId)
                ->forceDelete();

            ProductAttributeValue::where('product_attribute_id', $attributeId)->get()->each(
                function (ProductAttributeValue $v) {
                    $v->delete();
                }
            );
            $attr->delete();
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
            ->leftJoin('product_variants as pv', 'pv.product_variant_id', '=', 'pvav.product_variant_id')
            ->where(function ($w) {
                $w->whereNull('pv.product_variant_id')
                    ->orWhereNotNull('pv.deleted_at');
            });

        if ($attributeId) {
            $q->where('pvav.product_attribute_id', $attributeId);
        }
        if ($valueId) {
            $q->where('pvav.product_attribute_value_id', $valueId);
        }

        $ids = $q->pluck('pvav.product_variant_attribute_value_id');
        if ($ids->isEmpty()) {
            return;
        }

        DB::table('product_variant_attribute_values')
            ->whereIn('product_variant_attribute_value_id', $ids->all())
            ->delete();
    }

    public function updateAttribute(string $attributeId, array $data): ProductAttribute
    {
        $attr = ProductAttribute::where('product_attribute_id', $attributeId)->firstOrFail();

        if (isset($data['name']) && $data['name'] !== $attr->name) {
            $this->assertAttributeNotInOpenUse($attributeId);
        }
        if (isset($data['code']) && $data['code'] !== $attr->code) {
            $this->assertAttributeNotInOpenUse($attributeId);
            if (ProductAttribute::where('code', $data['code'])->where('product_attribute_id', '!=', $attributeId)->exists()) {
                throw new \InvalidArgumentException('کد ویژگی تکراری است.');
            }
        }

        $attr->fill(array_intersect_key($data, array_flip(['name', 'code', 'display_type', 'sort_order', 'is_active'])));
        $attr->row_version = (int) $attr->row_version + 1;
        $attr->save();

        return $attr->fresh(['values']);
    }

    private function assertAttributeNotInOpenUse(string $attributeId): void
    {
        $this->purgeOrphanVariantAttributeLinks($attributeId, null);
        if ($this->attributeUsedOnActiveVariant($attributeId, null)) {
            throw new \InvalidArgumentException('این ویژگی روی واحد فروش فعال استفاده شده و قابل تغییر نام نیست.');
        }
    }

    private function assertValueNotInOpenUse(string $valueId): void
    {
        $this->purgeOrphanVariantAttributeLinks(null, $valueId);
        if ($this->attributeUsedOnActiveVariant(null, $valueId)) {
            throw new \InvalidArgumentException('این مقدار روی واحد فروش فعال استفاده شده و قابل حذف نیست.');
        }
    }

    private function assertNoOpenDocumentOnAttribute(?string $attributeId, ?string $valueId): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('sales_order_items')) {
            return;
        }

        $variantIds = ProductVariantAttributeValue::query()
            ->when($attributeId, fn ($q) => $q->where('product_attribute_id', $attributeId))
            ->when($valueId, fn ($q) => $q->where('product_attribute_value_id', $valueId))
            ->pluck('product_variant_id')
            ->unique()
            ->filter()
            ->values()
            ->all();

        if ($variantIds === []) {
            return;
        }

        $openStatuses = [1, 2, 'open', 'confirmed', 'processing', 'partial', 'draft'];
        $q = DB::table('sales_order_items as soi')
            ->join('sales_orders as so', 'so.sales_order_id', '=', 'soi.sales_order_id')
            ->whereIn('soi.product_variant_id', $variantIds)
            ->whereNull('soi.deleted_at');

        if (\Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'status')) {
            $q->whereIn('so.status', $openStatuses);
        }
        if ($q->exists()) {
            throw new \InvalidArgumentException('به دلیل سفارش فروش باز مرتبط با این ویژگی، حذف/ویرایش مجاز نیست.');
        }
    }

    /**
     * @param  array<int, array<int, array<string, string>>>  $sets
     * @return array<int, array<int, array<string, string>>>
     */
    private function cartesian(array $sets): array
    {
        $result = [[]];
        foreach ($sets as $set) {
            $append = [];
            foreach ($result as $product) {
                foreach ($set as $item) {
                    $append[] = array_merge($product, [$item]);
                }
            }
            $result = $append;
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, string>>  $combo
     */
    private function combinationExists(string $templateId, array $combo): bool
    {
        $valueIds = array_map(fn ($c) => $c['product_attribute_value_id'], $combo);
        sort($valueIds);

        $variants = ProductVariant::where('product_template_id', $templateId)->get(['product_variant_id']);
        foreach ($variants as $v) {
            $linked = ProductVariantAttributeValue::where('product_variant_id', $v->product_variant_id)
                ->pluck('product_attribute_value_id')
                ->map(fn ($id) => (string) $id)
                ->sort()
                ->values()
                ->all();
            if ($linked === $valueIds) {
                return true;
            }
        }

        return false;
    }
}
