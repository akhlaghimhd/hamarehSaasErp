<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductCategory;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductCatalogService
{
    use VariantAttributeSupport;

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
        if (! empty($data['parent_category_id'])) {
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
        if (ProductTemplate::where('product_category_id', $id)->exists()) {
            throw new \InvalidArgumentException('دسته دارای محصول است و قابل حذف نیست.');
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

    public function createTemplate(array $data): ProductTemplate
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        return DB::transaction(function () use ($tenantId, $data) {
            if (ProductTemplate::where('code', $data['code'])->exists()) {
                throw new \InvalidArgumentException('کد قالب تکراری است.');
            }
            $template = ProductTemplate::create([
                'product_template_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_category_id' => $data['product_category_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'product_kind' => $data['product_kind'] ?? 'physical',
                'base_uom_code' => $data['base_uom_code'] ?? 'EA',
                'is_stockable' => array_key_exists('is_stockable', $data) ? (bool) $data['is_stockable'] : true,
                'is_purchasable' => array_key_exists('is_purchasable', $data) ? (bool) $data['is_purchasable'] : true,
                'is_sellable' => array_key_exists('is_sellable', $data) ? (bool) $data['is_sellable'] : true,
                'lifecycle_status' => $data['lifecycle_status'] ?? 1,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'row_version' => 1,
            ]);
            if ($data['create_default_variant'] ?? true) {
                $this->createVariantInternal($template, [
                    'sku' => $data['default_sku'] ?? $data['code'],
                    'name_override' => $data['name'],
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
                throw new \InvalidArgumentException('کد قالب تکراری است.');
            }
        }
        $template->fill([
            'product_category_id' => array_key_exists('product_category_id', $data) ? $data['product_category_id'] : $template->product_category_id,
            'code' => $data['code'] ?? $template->code,
            'name' => $data['name'] ?? $template->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $template->description,
            'product_kind' => $data['product_kind'] ?? $template->product_kind,
            'base_uom_code' => $data['base_uom_code'] ?? $template->base_uom_code,
            'is_stockable' => array_key_exists('is_stockable', $data) ? (bool) $data['is_stockable'] : $template->is_stockable,
            'is_purchasable' => array_key_exists('is_purchasable', $data) ? (bool) $data['is_purchasable'] : $template->is_purchasable,
            'is_sellable' => array_key_exists('is_sellable', $data) ? (bool) $data['is_sellable'] : $template->is_sellable,
            'lifecycle_status' => array_key_exists('lifecycle_status', $data) ? $data['lifecycle_status'] : $template->lifecycle_status,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $template->is_active,
            'row_version' => ((int) ($template->row_version ?? 1)) + 1,
        ]);
        $template->save();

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

    public function listVariants(?string $templateId = null, bool $onlyTrashed = false)
    {
        $q = ProductVariant::query()->with('template')->orderBy('sku');
        if ($onlyTrashed) {
            $q->onlyTrashed();
        }
        if ($templateId) {
            $q->where('product_template_id', $templateId);
        }

        $items = $q->get();
        $this->attachVariantAttributeValues($items);

        return $items;
    }

    public function restoreVariant(string $variantId): ProductVariant
    {
        $variant = ProductVariant::onlyTrashed()->where('product_variant_id', $variantId)->firstOrFail();
        $variant->restore();
        $variant->update(['row_version' => ((int) ($variant->row_version ?? 1)) + 1]);

        return $variant->fresh('template');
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
        if (array_key_exists('is_active', $data) && ! (bool) $data['is_active'] && $variant->is_active) {
            $this->assertNoOpenDocumentOnVariant($variantId);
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
            'length_val' => array_key_exists('length_val', $data) ? $data['length_val'] : $variant->length_val,
            'width_val' => array_key_exists('width_val', $data) ? $data['width_val'] : $variant->width_val,
            'height_val' => array_key_exists('height_val', $data) ? $data['height_val'] : $variant->height_val,
            'dimension_uom_code' => array_key_exists('dimension_uom_code', $data) ? $data['dimension_uom_code'] : $variant->dimension_uom_code,
            'min_order_qty' => array_key_exists('min_order_qty', $data) ? $data['min_order_qty'] : $variant->min_order_qty,
            'order_multiple' => array_key_exists('order_multiple', $data) ? $data['order_multiple'] : $variant->order_multiple,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $variant->notes,
            'image_url' => array_key_exists('image_url', $data) ? $data['image_url'] : $variant->image_url,
            'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
        ]);

        if (array_key_exists('attribute_values', $data) && is_array($data['attribute_values'])) {
            $this->syncVariantAttributeValues($variant, $data['attribute_values']);
        }
        $fresh = $variant->fresh('template');
        if ($fresh) {
            $this->attachVariantAttributeValues(collect([$fresh]));
        }

        return $fresh;
    }

    public function deleteVariant(string $variantId): void
    {
        $variant = ProductVariant::where('product_variant_id', $variantId)->firstOrFail();
        $activeCount = ProductVariant::where('product_template_id', $variant->product_template_id)->count();
        if ($activeCount <= 1) {
            throw new \InvalidArgumentException('حداقل یک واحد فروش فعال برای هر محصول الزامی است.');
        }
        $this->assertNoOpenDocumentOnVariant($variantId);
        $variant->update(['row_version' => ((int) ($variant->row_version ?? 1)) + 1]);
        $variant->delete();
    }

    public function forceDeleteVariant(string $variantId): void
    {
        $variant = ProductVariant::onlyTrashed()->where('product_variant_id', $variantId)->firstOrFail();
        $this->assertNoOpenDocumentOnVariant($variantId, true);
        DB::transaction(function () use ($variant, $variantId) {
            if (\Illuminate\Support\Facades\Schema::hasTable('product_variant_attribute_values')) {
                DB::table('product_variant_attribute_values')->where('product_variant_id', $variantId)->delete();
            }
            $variant->forceDelete();
        });
    }

    private function assertNoOpenDocumentOnVariant(string $variantId, bool $includeTrashedVariant = false): void
    {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('sales_order_items')
                && \Illuminate\Support\Facades\Schema::hasTable('sales_orders')
                && \Illuminate\Support\Facades\Schema::hasColumn('sales_order_items', 'product_variant_id')) {
                $q = DB::table('sales_order_items as soi')
                    ->join('sales_orders as so', 'so.sales_order_id', '=', 'soi.sales_order_id')
                    ->where('soi.product_variant_id', $variantId);
                if (\Illuminate\Support\Facades\Schema::hasColumn('sales_order_items', 'deleted_at')) {
                    $q->whereNull('soi.deleted_at');
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'deleted_at')) {
                    $q->whereNull('so.deleted_at');
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'status')) {
                    $q->whereNotIn('so.status', [4, 5, 0, '4', '5', '0', 'completed', 'cancelled', 'canceled', 'closed']);
                }
                if ($q->exists()) {
                    throw new \InvalidArgumentException('این واحد فروش در سفارش فروش باز استفاده شده و حذف/غیرفعال مجاز نیست.');
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('inv_stock_reservations')
                && \Illuminate\Support\Facades\Schema::hasColumn('inv_stock_reservations', 'product_variant_id')) {
                $rq = DB::table('inv_stock_reservations')->where('product_variant_id', $variantId);
                if (\Illuminate\Support\Facades\Schema::hasColumn('inv_stock_reservations', 'qty_reserved')) {
                    $rq->where('qty_reserved', '>', 0);
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn('inv_stock_reservations', 'quantity_reserved')) {
                    $rq->where('quantity_reserved', '>', 0);
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('inv_stock_reservations', 'status')) {
                    $rq->where('status', 1);
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('inv_stock_reservations', 'deleted_at')) {
                    $rq->whereNull('deleted_at');
                }
                if ($rq->exists()) {
                    throw new \InvalidArgumentException('این واحد فروش رزرو موجودی باز دارد و حذف/غیرفعال مجاز نیست.');
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('purchase_order_items')
                && \Illuminate\Support\Facades\Schema::hasTable('purchase_orders')
                && \Illuminate\Support\Facades\Schema::hasColumn('purchase_order_items', 'product_variant_id')) {
                $pq = DB::table('purchase_order_items as poi')
                    ->join('purchase_orders as po', 'po.purchase_order_id', '=', 'poi.purchase_order_id')
                    ->where('poi.product_variant_id', $variantId);
                if (\Illuminate\Support\Facades\Schema::hasColumn('purchase_order_items', 'deleted_at')) {
                    $pq->whereNull('poi.deleted_at');
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('purchase_orders', 'deleted_at')) {
                    $pq->whereNull('po.deleted_at');
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('purchase_orders', 'status')) {
                    $pq->whereNotIn('po.status', [4, 5, 0, '4', '5', '0', 'completed', 'cancelled', 'canceled', 'closed']);
                }
                if ($pq->exists()) {
                    throw new \InvalidArgumentException('این واحد فروش در سفارش خرید باز استفاده شده و حذف/غیرفعال مجاز نیست.');
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('mfg_production_orders')) {
                $mq = DB::table('mfg_production_orders');
                $mq->where(function ($w) use ($variantId) {
                    $hasAny = false;
                    if (\Illuminate\Support\Facades\Schema::hasColumn('mfg_production_orders', 'finished_variant_id')) {
                        $w->orWhere('finished_variant_id', $variantId);
                        $hasAny = true;
                    }
                    if (\Illuminate\Support\Facades\Schema::hasColumn('mfg_production_orders', 'product_variant_id')) {
                        $w->orWhere('product_variant_id', $variantId);
                        $hasAny = true;
                    }
                    if (! $hasAny) {
                        $w->whereRaw('1 = 0');
                    }
                });
                if (\Illuminate\Support\Facades\Schema::hasColumn('mfg_production_orders', 'status')) {
                    $mq->whereNotIn('status', [0, 4, '0', '4', 'completed', 'cancelled', 'canceled']);
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('mfg_production_orders', 'deleted_at')) {
                    $mq->whereNull('deleted_at');
                }
                if ($mq->exists()) {
                    throw new \InvalidArgumentException('این واحد فروش در سفارش تولید باز استفاده شده و حذف/غیرفعال مجاز نیست.');
                }
            }
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('assertNoOpenDocumentOnVariant skipped: '.$e->getMessage(), [
                'variant_id' => $variantId,
            ]);
        }
    }

    private function createVariantInternal(ProductTemplate $template, array $data): ProductVariant
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $sku = $data['sku'] ?? null;
        if (! $sku) {
            throw new \InvalidArgumentException('SKU الزامی است.');
        }
        if (ProductVariant::where('sku', $sku)->exists()) {
            throw new \InvalidArgumentException('SKU تکراری است.');
        }

        $variant = ProductVariant::create([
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
            'length_val' => $data['length_val'] ?? null,
            'width_val' => $data['width_val'] ?? null,
            'height_val' => $data['height_val'] ?? null,
            'dimension_uom_code' => $data['dimension_uom_code'] ?? null,
            'min_order_qty' => $data['min_order_qty'] ?? null,
            'order_multiple' => $data['order_multiple'] ?? null,
            'notes' => $data['notes'] ?? null,
            'image_url' => $data['image_url'] ?? null,
            'row_version' => 1,
        ]);

        if (! empty($data['attribute_values']) && is_array($data['attribute_values'])) {
            $this->syncVariantAttributeValues($variant, $data['attribute_values']);
        }
        $this->attachVariantAttributeValues(collect([$variant]));

        return $variant;
    }
}
