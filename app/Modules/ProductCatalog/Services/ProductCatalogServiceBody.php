<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductCategory;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\ProductCatalog\Support\OutboxPublisher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProductCatalogServiceBody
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
        if (! empty($data['parent_category_id'])) {
            ProductCategory::where('product_category_id', $data['parent_category_id'])->firstOrFail();
        }

        try {
            return ProductCategory::create([
                'product_category_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'parent_category_id' => $data['parent_category_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'created_by' => $this->actorId(),
                'row_version' => 1,
            ]);
        } catch (QueryException $e) {
            $this->rethrowUniqueAsValidation($e, 'کد دسته‌بندی تکراری است.');
        }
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
            'updated_by' => $this->actorId(),
            'row_version' => ((int) ($category->row_version ?? 1)) + 1,
        ]);
        try {
            $category->save();
        } catch (QueryException $e) {
            $this->rethrowUniqueAsValidation($e, 'کد دسته‌بندی تکراری است.');
        }

        return $category->fresh();
    }

    public function deleteCategory(string $id): void
    {
        $category = ProductCategory::where('product_category_id', $id)->firstOrFail();
        if (ProductTemplate::where('product_category_id', $id)->exists()) {
            throw new \InvalidArgumentException('دسته دارای محصول است و قابل حذف نیست.');
        }
        $category->update([
            'deleted_by' => $this->actorId(),
            'row_version' => ((int) ($category->row_version ?? 1)) + 1,
        ]);
        $category->delete();
    }

    public function listTemplates(array $filters = []): array
    {
        $onlyTrashed = (bool) ($filters['only_trashed'] ?? false);
        $perPage = (int) ($filters['per_page'] ?? 25);
        $perPage = max(1, min(100, $perPage));
        $page = max(1, (int) ($filters['page'] ?? 1));

        $q = ProductTemplate::query()
            ->with('category')
            ->withCount(['variants as variants_count']);

        if ($onlyTrashed) {
            $q->onlyTrashed();
        }

        $term = isset($filters['q']) && is_string($filters['q']) ? trim($filters['q']) : '';
        if ($term !== '') {
            $like = '%'.$term.'%';
            $q->where(function ($qq) use ($like) {
                $qq->where('code', 'ilike', $like)
                    ->orWhere('name', 'ilike', $like);
            });
        }

        if (! empty($filters['product_category_id']) && is_string($filters['product_category_id'])) {
            $q->where('product_category_id', $filters['product_category_id']);
        }

        if (array_key_exists('lifecycle_status', $filters)
            && $filters['lifecycle_status'] !== null
            && $filters['lifecycle_status'] !== '') {
            $q->where('lifecycle_status', (int) $filters['lifecycle_status']);
        }

        if (array_key_exists('is_active', $filters)
            && $filters['is_active'] !== null
            && $filters['is_active'] !== '') {
            $raw = $filters['is_active'];
            if (is_bool($raw)) {
                $q->where('is_active', $raw);
            } else {
                $parsed = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $q->where('is_active', $parsed);
                }
            }
        }

        $sort = is_string($filters['sort'] ?? null) ? (string) $filters['sort'] : 'created_at';
        $allowedSort = ['created_at', 'updated_at', 'name', 'code', 'lifecycle_status'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }
        $dir = strtolower((string) ($filters['direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $q->orderBy($sort, $dir);
        if ($sort !== 'code') {
            $q->orderBy('code');
        }

        $paginator = $q->paginate($perPage, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()->values(),
            'meta' => [
                'total' => (int) $paginator->total(),
                'per_page' => (int) $paginator->perPage(),
                'current_page' => (int) $paginator->currentPage(),
                'last_page' => (int) $paginator->lastPage(),
            ],
        ];
    }

    public function getTemplate(string $id, bool $withTrashed = false): ?ProductTemplate
    {
        $q = ProductTemplate::query()->with(['category']);
        if ($withTrashed) {
            $q->withTrashed();
        }

        return $q->where('product_template_id', $id)->first();
    }

    public function createTemplate(array $data): ProductTemplate
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $actor = $this->actorId();

        return DB::transaction(function () use ($tenantId, $data, $actor) {
            if (ProductTemplate::where('code', $data['code'])->exists()) {
                throw new \InvalidArgumentException('کد قالب تکراری است.');
            }

            $payload = [
                'product_template_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_category_id' => $data['product_category_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'base_uom_code' => $data['base_uom_code'] ?? 'EA',
                'is_stockable' => array_key_exists('is_stockable', $data) ? (bool) $data['is_stockable'] : true,
                'is_purchasable' => array_key_exists('is_purchasable', $data) ? (bool) $data['is_purchasable'] : true,
                'is_sellable' => array_key_exists('is_sellable', $data) ? (bool) $data['is_sellable'] : true,
                'lifecycle_status' => $data['lifecycle_status'] ?? 1,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'created_by' => $actor,
                'row_version' => 1,
            ];

            foreach ([
                'is_manufacturable',
                'is_service',
                'is_digital',
                'is_license',
                'is_subscription',
                'is_bundle',
                'tax_category_code',
                'default_fulfillment_profile',
            ] as $optional) {
                if (array_key_exists($optional, $data)) {
                    $payload[$optional] = $data[$optional];
                }
            }

            try {
                $template = ProductTemplate::create($payload);
            } catch (QueryException $e) {
                $this->rethrowUniqueAsValidation($e, 'کد قالب تکراری است.');
            }

            if ($data['create_default_variant'] ?? true) {
                $this->createVariantInternal($template, [
                    'sku' => $data['default_sku'] ?? $data['code'],
                    'name_override' => $data['name'],
                    'is_active' => true,
                ]);
            }

            OutboxPublisher::publish(
                (string) $tenantId,
                'product_template',
                (string) $template->product_template_id,
                'product_catalog.template.created.v1',
                [
                    'product_template_id' => $template->product_template_id,
                    'code' => $template->code,
                    'name' => $template->name,
                    'lifecycle_status' => $template->lifecycle_status,
                ]
            );

            return $template->load('category');
        });
    }

    public function updateTemplate(string $id, array $data): ProductTemplate
    {
        $template = ProductTemplate::where('product_template_id', $id)->firstOrFail();

        if (array_key_exists('row_version', $data) && $data['row_version'] !== null) {
            $expected = (int) $data['row_version'];
            $current = (int) ($template->row_version ?? 1);
            if ($expected !== $current) {
                throw new \RuntimeException(
                    'این محصول توسط کاربر دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.',
                    409
                );
            }
        }

        if (isset($data['code']) && $data['code'] !== $template->code) {
            if (ProductTemplate::where('code', $data['code'])->where('product_template_id', '!=', $id)->exists()) {
                throw new \InvalidArgumentException('کد قالب تکراری است.');
            }
        }
        $fill = [
            'product_category_id' => array_key_exists('product_category_id', $data) ? $data['product_category_id'] : $template->product_category_id,
            'code' => $data['code'] ?? $template->code,
            'name' => $data['name'] ?? $template->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $template->description,
            'base_uom_code' => $data['base_uom_code'] ?? $template->base_uom_code,
            'is_stockable' => array_key_exists('is_stockable', $data) ? (bool) $data['is_stockable'] : $template->is_stockable,
            'is_purchasable' => array_key_exists('is_purchasable', $data) ? (bool) $data['is_purchasable'] : $template->is_purchasable,
            'is_sellable' => array_key_exists('is_sellable', $data) ? (bool) $data['is_sellable'] : $template->is_sellable,
            'lifecycle_status' => array_key_exists('lifecycle_status', $data) ? $data['lifecycle_status'] : $template->lifecycle_status,
            'updated_by' => $this->actorId(),
            'row_version' => ((int) ($template->row_version ?? 1)) + 1,
        ];
        foreach ([
            'is_manufacturable',
            'is_service',
            'is_digital',
            'is_license',
            'is_subscription',
            'is_bundle',
            'tax_category_code',
            'default_fulfillment_profile',
            'is_active',
        ] as $optional) {
            if (array_key_exists($optional, $data)) {
                $fill[$optional] = $data[$optional];
            }
        }
        $template->fill($fill);
        try {
            $template->save();
        } catch (QueryException $e) {
            $this->rethrowUniqueAsValidation($e, 'کد قالب تکراری است.');
        }

        $fresh = $template->fresh(['category']);
        OutboxPublisher::publish(
            (string) $template->tenant_id,
            'product_template',
            (string) $template->product_template_id,
            'product_catalog.template.updated.v1',
            [
                'product_template_id' => $template->product_template_id,
                'code' => $fresh?->code ?? $template->code,
                'lifecycle_status' => $fresh?->lifecycle_status ?? $template->lifecycle_status,
                'row_version' => $fresh?->row_version ?? $template->row_version,
            ]
        );

        return $fresh;
    }

    public function deleteTemplate(string $id): void
    {
        $template = ProductTemplate::where('product_template_id', $id)->firstOrFail();

        $variantIds = ProductVariant::where('product_template_id', $template->product_template_id)
            ->pluck('product_variant_id');
        foreach ($variantIds as $vid) {
            $this->assertNoOpenDocumentOnVariant((string) $vid);
        }

        $actor = $this->actorId();
        DB::transaction(function () use ($template, $actor) {
            ProductVariant::where('product_template_id', $template->product_template_id)->get()->each(
                function (ProductVariant $variant) use ($actor) {
                    $variant->update([
                        'deleted_by' => $actor,
                        'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
                    ]);
                    $variant->delete();
                }
            );
            $template->update([
                'deleted_by' => $actor,
                'row_version' => ((int) ($template->row_version ?? 1)) + 1,
            ]);
            $template->delete();
        });

        OutboxPublisher::publish(
            (string) $template->tenant_id,
            'product_template',
            (string) $template->product_template_id,
            'product_catalog.template.deleted.v1',
            [
                'product_template_id' => $template->product_template_id,
                'code' => $template->code,
            ]
        );
    }

    public function listVariants(?string $templateId = null, bool $onlyTrashed = false, bool $withAttributes = true)
    {
        $q = ProductVariant::query()->orderBy('sku');
        if ($onlyTrashed) {
            $q->onlyTrashed();
        }
        if ($templateId) {
            $q->where('product_template_id', $templateId);
        }

        $q->select([
            'product_variant_id',
            'tenant_id',
            'product_template_id',
            'sku',
            'barcode',
            'name_override',
            'is_active',
            'is_stockable',
            'valuation_method',
            'requires_batch',
            'requires_serial',
            'min_order_qty',
            'order_multiple',
            'image_url',
            'row_version',
            'created_at',
            'updated_at',
            'deleted_at',
        ]);

        $items = $q->get();
        if ($withAttributes) {
            $this->attachVariantAttributeValues($items);
        } else {
            foreach ($items as $item) {
                $item->setAttribute('attribute_values', []);
            }
        }

        return $items;
    }

    public function restoreVariant(string $variantId): ProductVariant
    {
        $variant = ProductVariant::onlyTrashed()->where('product_variant_id', $variantId)->firstOrFail();
        $variant->restore();
        $variant->update([
            'updated_by' => $this->actorId(),
            'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
        ]);

        return $variant->fresh();
    }

    public function createVariant(string $templateId, array $data): ProductVariant
    {
        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        return $this->createVariantInternal($template, $data);
    }

    public function updateVariant(string $variantId, array $data): ProductVariant
    {
        $variant = ProductVariant::where('product_variant_id', $variantId)->firstOrFail();

        if (array_key_exists('row_version', $data) && $data['row_version'] !== null) {
            $expected = (int) $data['row_version'];
            $current = (int) ($variant->row_version ?? 1);
            if ($expected !== $current) {
                throw new \RuntimeException(
                    'این واحد فروش توسط کاربر دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.',
                    409
                );
            }
        }

        if (isset($data['sku']) && $data['sku'] !== $variant->sku) {
            if (ProductVariant::where('sku', $data['sku'])->where('product_variant_id', '!=', $variantId)->exists()) {
                throw new \InvalidArgumentException('SKU تکراری است.');
            }
        }
        if (array_key_exists('is_active', $data) && ! (bool) $data['is_active'] && $variant->is_active) {
            $this->assertNoOpenDocumentOnVariant($variantId);
        }
        try {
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
                'updated_by' => $this->actorId(),
                'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
            ]);
        } catch (QueryException $e) {
            $this->rethrowUniqueAsValidation($e, 'SKU تکراری است.');
        }

        if (array_key_exists('attribute_values', $data) && is_array($data['attribute_values'])) {
            $this->syncVariantAttributeValues($variant, $data['attribute_values']);
        }
        $fresh = $variant->fresh();
        if ($fresh) {
            $this->attachVariantAttributeValues(collect([$fresh]));
        }

        OutboxPublisher::publish(
            (string) $variant->tenant_id,
            'product_variant',
            (string) $variant->product_variant_id,
            'product_catalog.variant.updated.v1',
            [
                'product_variant_id' => $variant->product_variant_id,
                'product_template_id' => $variant->product_template_id,
                'sku' => $fresh?->sku ?? $variant->sku,
                'row_version' => $fresh?->row_version ?? $variant->row_version,
            ]
        );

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
        $variant->update([
            'deleted_by' => $this->actorId(),
            'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
        ]);
        $variant->delete();

        OutboxPublisher::publish(
            (string) $variant->tenant_id,
            'product_variant',
            (string) $variant->product_variant_id,
            'product_catalog.variant.deleted.v1',
            [
                'product_variant_id' => $variant->product_variant_id,
                'product_template_id' => $variant->product_template_id,
                'sku' => $variant->sku,
            ]
        );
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

    private function actorId(): ?string
    {
        $id = Auth::id();

        return $id !== null ? (string) $id : null;
    }

    private function rethrowUniqueAsValidation(QueryException $e, string $message): void
    {
        $sqlState = $e->errorInfo[0] ?? '';
        if ($sqlState === '23505' || $sqlState === '23000') {
            throw new \InvalidArgumentException($message);
        }
        throw $e;
    }

    private function assertNoOpenDocumentOnVariant(string $variantId, bool $includeSoftDeletedDocs = false): void
    {
        CrossModuleVariantUsageGuard::assertSafeToRemove($variantId, $includeSoftDeletedDocs);
    }

    private function createVariantInternal(ProductTemplate $template, array $data): ProductVariant
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        if (ProductVariant::where('sku', $data['sku'])->exists()) {
            throw new \InvalidArgumentException('SKU تکراری است.');
        }

        try {
            $variant = ProductVariant::create([
                'product_variant_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_template_id' => $template->product_template_id,
                'sku' => $data['sku'],
                'barcode' => $data['barcode'] ?? null,
                'name_override' => $data['name_override'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'is_stockable' => array_key_exists('is_stockable', $data) ? $data['is_stockable'] : $template->is_stockable,
                'requires_batch' => (bool) ($data['requires_batch'] ?? false),
                'requires_serial' => (bool) ($data['requires_serial'] ?? false),
                'created_by' => $this->actorId(),
                'row_version' => 1,
            ]);
        } catch (QueryException $e) {
            $this->rethrowUniqueAsValidation($e, 'SKU تکراری است.');
        }

        if (! empty($data['attribute_values']) && is_array($data['attribute_values'])) {
            $this->syncVariantAttributeValues($variant, $data['attribute_values']);
        }

        $this->attachVariantAttributeValues(collect([$variant]));

        OutboxPublisher::publish(
            (string) $tenantId,
            'product_variant',
            (string) $variant->product_variant_id,
            'product_catalog.variant.created.v1',
            [
                'product_variant_id' => $variant->product_variant_id,
                'product_template_id' => $template->product_template_id,
                'sku' => $variant->sku,
            ]
        );

        return $variant;
    }
}
