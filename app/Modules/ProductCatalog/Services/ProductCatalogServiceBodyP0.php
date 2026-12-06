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

trait ProductCatalogServiceBodyP0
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
}
