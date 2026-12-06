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

    // RESTORE_MARKER_SEE_FULL_FILE
}
