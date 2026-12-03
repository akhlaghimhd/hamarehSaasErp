<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductCategory;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ProductCatalog W0 — categories, templates, variants.
 * Does not own stock or prices.
 */
class ProductCatalogService
{
    public function listCategories(bool $onlyTrashed = false)
    {
        $q = ProductCategory::query()->orderBy('sort_order')->orderBy('code');

        if ($onlyTrashed) {
            $q->onlyTrashed();
        }

        return $q->get();
    }

    public function createCategory(array $data): ProductCategory
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        if (ProductCategory::where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد دسته‌بندی تکراری است.');
        }

        if (!empty($data['parent_category_id'])) {
            ProductCategory::where('product_category_id', $data['parent_category_id'])->firstOrFail();
        }

        return ProductCategory::create([
            'product_category_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'parent_category_id' => $data['parent_category_id'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'row_version' => 1,
        ]);
    }

    public function updateCategory(string $id, array $data): ProductCategory
    {
        $category = ProductCategory::where('product_category_id', $id)->firstOrFail();

        if (isset($data['code']) && $data['code'] !== $category->code) {
            if (ProductCategory::where('code', $data['code'])->where('product_category_id', '!=', $id)->exists()) {
                throw new \InvalidArgumentException('کد دسته‌بندی تکراری است.');
            }
        }

        $category->fill([
            'parent_category_id' => array_key_exists('parent_category_id', $data) ? $data['parent_category_id'] : $category->parent_category_id,
            'code' => $data['code'] ?? $category->code,
            'name' => $data['name'] ?? $category->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $category->description,
            'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $category->sort_order,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $category->is_active,
            'row_version' => ((int) ($category->row_version ?? 1)) + 1,
        ]);
        $category->save();

        return $category->fresh();
    }

    public function deleteCategory(string $id): void
    {
        $category = ProductCategory::where('product_category_id', $id)->firstOrFail();

        if ($category->children()->exists()) {
            throw new \InvalidArgumentException('دسته‌بندی دارای زیرمجموعه است و قابل حذف نیست.');
        }

        if ($category->templates()->exists()) {
            throw new \InvalidArgumentException('دسته‌بندی به قالب محصول متصل است و قابل حذف نیست.');
        }

        $category->update(['row_version' => ((int) ($category->row_version ?? 1)) + 1]);
        $category->delete();
    }

    public function listTemplates(bool $onlyTrashed = false)
    {
        $q = ProductTemplate::query()->with('category')->orderByDesc('created_at');

        if ($onlyTrashed) {
            $q->onlyTrashed();
        }

        return $q->get();
    }

    public function getTemplate(string $id, bool $withTrashed = false): ?ProductTemplate
    {
        $q = ProductTemplate::query()->with(['category', 'variants']);
        if ($withTrashed) {
            $q->withTrashed();
        }

        return $q->where('product_template_id', $id)->first();
    }

    /**
     * Create template and optionally one default variant (simple product path).
     */
    public function createTemplate(array $data): ProductTemplate
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        if (ProductTemplate::where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد قالب محصول تکراری است.');
        }

        if (!empty($data['product_category_id'])) {
            ProductCategory::where('product_category_id', $data['product_category_id'])->firstOrFail();
        }

        return DB::transaction(function () use ($tenantId, $data) {
            $template = ProductTemplate::create([
                'product_template_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_category_id' => $data['product_category_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_stockable' => $data['is_stockable'] ?? true,
                'is_sellable' => $data['is_sellable'] ?? true,
                'is_purchasable' => $data['is_purchasable'] ?? true,
                'is_manufacturable' => $data['is_manufacturable'] ?? false,
                'is_service' => $data['is_service'] ?? false,
                'is_digital' => $data['is_digital'] ?? false,
                'is_license' => $data['is_license'] ?? false,
                'is_subscription' => $data['is_subscription'] ?? false,
                'is_bundle' => $data['is_bundle'] ?? false,
                'lifecycle_status' => (int) ($data['lifecycle_status'] ?? ProductTemplate::LIFECYCLE_DRAFT),
                'base_uom_code' => $data['base_uom_code'] ?? null,
                'tax_category_code' => $data['tax_category_code'] ?? null,
                'default_fulfillment_profile' => (int) ($data['default_fulfillment_profile'] ?? 1),
                'row_version' => 1,
            ]);

            $createDefaultVariant = $data['create_default_variant'] ?? true;
            if ($createDefaultVariant) {
                $sku = $data['default_sku'] ?? $data['code'];
                $this->createVariantInternal($template, [
                    'sku' => $sku,
                    'name_override' => null,
                    'is_active' => true,
                ]);
            }

            return $template->load('variants');
        });
    }

    public function updateTemplate(string $id, array $data): ProductTemplate
    {
        $template = ProductTemplate::where('product_template_id', $id)->firstOrFail();

        if (isset($data['code']) && $data['code'] !== $template->code) {
            if (ProductTemplate::where('code', $data['code'])->where('product_template_id', '!=', $id)->exists()) {
                throw new \InvalidArgumentException('کد قالب محصول تکراری است.');
            }
        }

        $flags = [
            'is_stockable', 'is_sellable', 'is_purchasable', 'is_manufacturable',
            'is_service', 'is_digital', 'is_license', 'is_subscription', 'is_bundle',
        ];

        $payload = [
            'code' => $data['code'] ?? $template->code,
            'name' => $data['name'] ?? $template->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $template->description,
            'product_category_id' => array_key_exists('product_category_id', $data) ? $data['product_category_id'] : $template->product_category_id,
            'lifecycle_status' => array_key_exists('lifecycle_status', $data) ? (int) $data['lifecycle_status'] : $template->lifecycle_status,
            'base_uom_code' => array_key_exists('base_uom_code', $data) ? $data['base_uom_code'] : $template->base_uom_code,
            'tax_category_code' => array_key_exists('tax_category_code', $data) ? $data['tax_category_code'] : $template->tax_category_code,
            'default_fulfillment_profile' => array_key_exists('default_fulfillment_profile', $data)
                ? (int) $data['default_fulfillment_profile']
                : $template->default_fulfillment_profile,
            'row_version' => ((int) ($template->row_version ?? 1)) + 1,
        ];

        foreach ($flags as $flag) {
            if (array_key_exists($flag, $data)) {
                $payload[$flag] = (bool) $data[$flag];
            }
        }

        $template->update($payload);

        return $template->fresh(['variants', 'category']);
    }

    public function deleteTemplate(string $id): void
    {
        $template = ProductTemplate::where('product_template_id', $id)->firstOrFail();

        DB::transaction(function () use ($template) {
            foreach ($template->variants as $variant) {
                $variant->update(['row_version' => ((int) ($variant->row_version ?? 1)) + 1]);
                $variant->delete();
            }
            $template->update(['row_version' => ((int) ($template->row_version ?? 1)) + 1]);
            $template->delete();
        });
    }

    public function listVariants(?string $templateId = null)
    {
        $q = ProductVariant::query()->with('template')->orderBy('sku');
        if ($templateId) {
            $q->where('product_template_id', $templateId);
        }

        return $q->get();
    }

    public function createVariant(string $templateId, array $data): ProductVariant
    {
        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        return $this->createVariantInternal($template, $data);
    }

    public function updateVariant(string $variantId, array $data): ProductVariant
    {
        $variant = ProductVariant::where('product_variant_id', $variantId)->firstOrFail();

        if (isset($data['sku']) && $data['sku'] !== $variant->sku) {
            if (ProductVariant::where('sku', $data['sku'])->where('product_variant_id', '!=', $variantId)->exists()) {
                throw new \InvalidArgumentException('SKU تکراری است.');
            }
        }

        $variant->update([
            'sku' => $data['sku'] ?? $variant->sku,
            'barcode' => array_key_exists('barcode', $data) ? $data['barcode'] : $variant->barcode,
            'name_override' => array_key_exists('name_override', $data) ? $data['name_override'] : $variant->name_override,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $variant->is_active,
            'is_stockable' => array_key_exists('is_stockable', $data) ? $data['is_stockable'] : $variant->is_stockable,
            'valuation_method' => array_key_exists('valuation_method', $data) ? $data['valuation_method'] : $variant->valuation_method,
            'requires_batch' => array_key_exists('requires_batch', $data) ? (bool) $data['requires_batch'] : $variant->requires_batch,
            'requires_serial' => array_key_exists('requires_serial', $data) ? (bool) $data['requires_serial'] : $variant->requires_serial,
            'weight_net' => array_key_exists('weight_net', $data) ? $data['weight_net'] : $variant->weight_net,
            'weight_gross' => array_key_exists('weight_gross', $data) ? $data['weight_gross'] : $variant->weight_gross,
            'weight_uom_code' => array_key_exists('weight_uom_code', $data) ? $data['weight_uom_code'] : $variant->weight_uom_code,
            'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
        ]);

        return $variant->fresh('template');
    }

    public function deleteVariant(string $variantId): void
    {
        $variant = ProductVariant::where('product_variant_id', $variantId)->firstOrFail();
        $count = ProductVariant::where('product_template_id', $variant->product_template_id)->count();
        if ($count <= 1) {
            throw new \InvalidArgumentException('حداقل یک Variant برای هر قالب الزامی است.');
        }
        $variant->update(['row_version' => ((int) ($variant->row_version ?? 1)) + 1]);
        $variant->delete();
    }

    private function createVariantInternal(ProductTemplate $template, array $data): ProductVariant
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $sku = $data['sku'] ?? null;
        if (!$sku) {
            throw new \InvalidArgumentException('SKU الزامی است.');
        }

        if (ProductVariant::where('sku', $sku)->exists()) {
            throw new \InvalidArgumentException('SKU تکراری است.');
        }

        return ProductVariant::create([
            'product_variant_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'product_template_id' => $template->product_template_id,
            'sku' => $sku,
            'barcode' => $data['barcode'] ?? null,
            'name_override' => $data['name_override'] ?? null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'is_stockable' => $data['is_stockable'] ?? null,
            'valuation_method' => $data['valuation_method'] ?? null,
            'requires_batch' => $data['requires_batch'] ?? false,
            'requires_serial' => $data['requires_serial'] ?? false,
            'weight_net' => $data['weight_net'] ?? null,
            'weight_gross' => $data['weight_gross'] ?? null,
            'weight_uom_code' => $data['weight_uom_code'] ?? null,
            'row_version' => 1,
        ]);
    }
}
