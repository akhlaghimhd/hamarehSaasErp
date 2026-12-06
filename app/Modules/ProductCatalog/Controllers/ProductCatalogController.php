<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Requests\SetTemplateAttributeMatrixRequest;
use App\Modules\ProductCatalog\Requests\StoreProductAttributeRequest;
use App\Modules\ProductCatalog\Requests\StoreProductAttributeValueRequest;
use App\Modules\ProductCatalog\Requests\StoreProductCategoryRequest;
use App\Modules\ProductCatalog\Requests\StoreProductTemplateRequest;
use App\Modules\ProductCatalog\Requests\StoreProductVariantRequest;
use App\Modules\ProductCatalog\Requests\UpdateProductAttributeRequest;
use App\Modules\ProductCatalog\Requests\UpdateProductCategoryRequest;
use App\Modules\ProductCatalog\Requests\UpdateProductTemplateRequest;
use App\Modules\ProductCatalog\Requests\UpdateProductVariantRequest;
use App\Modules\ProductCatalog\Services\FulfillmentProfileCatalog;
use App\Modules\ProductCatalog\Services\ProductUomCatalog;
use App\Modules\ProductCatalog\Services\ProductTaxCategoryCatalog;
use App\Modules\ProductCatalog\Services\ManufacturableBomGate;
use App\Modules\ProductCatalog\Services\ProductAttributeService;
use App\Modules\ProductCatalog\Services\ProductCatalogService;
use App\Modules\ProductCatalog\Services\ProductTemplateFlagPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogController extends Controller
{
    public function __construct(
        private readonly ProductCatalogService $service,
        private readonly ProductAttributeService $attributeService,
    ) {}

    public function fulfillmentProfilesIndex(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => FulfillmentProfileCatalog::all(),
        ]);
    }

    public function uomCodesIndex(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductUomCatalog::all(),
        ]);
    }

    public function taxCategoriesIndex(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductTaxCategoryCatalog::all(),
        ]);
    }

    public function categoriesIndex(Request $request): JsonResponse
    {
        $items = $this->service->listCategories($request->boolean('only_trashed'));

        return response()->json(['status' => 'success', 'data' => $items]);
    }

    public function categoriesStore(StoreProductCategoryRequest $request): JsonResponse
    {
        try {
            $item = $this->service->createCategory($request->validated());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'دسته ایجاد شد.', 'data' => $item], 201);
    }

    public function categoriesUpdate(string $productCategoryId, UpdateProductCategoryRequest $request): JsonResponse
    {
        try {
            $item = $this->service->updateCategory($productCategoryId, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'دسته به‌روز شد.', 'data' => $item]);
    }

    public function categoriesDestroy(string $productCategoryId): JsonResponse
    {
        try {
            $this->service->deleteCategory($productCategoryId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'دسته حذف شد.']);
    }

    public function templatesIndex(Request $request): JsonResponse
    {
        $result = $this->service->listTemplates([
            'only_trashed' => $request->boolean('only_trashed'),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 25),
            'q' => $request->query('q'),
            'product_category_id' => $request->query('product_category_id'),
            'lifecycle_status' => $request->query('lifecycle_status'),
            'is_active' => $request->query('is_active'),
            'sort' => $request->query('sort'),
            'direction' => $request->query('direction'),
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $result['items'],
            'meta' => $result['meta'],
        ]);
    }

    public function templatesStore(StoreProductTemplateRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            ProductTemplateFlagPolicy::assertEffectiveFlags([
                'is_stockable' => array_key_exists('is_stockable', $data) ? (bool) $data['is_stockable'] : true,
                'is_service' => (bool) ($data['is_service'] ?? false),
                'is_digital' => (bool) ($data['is_digital'] ?? false),
                'is_license' => (bool) ($data['is_license'] ?? false),
                'is_subscription' => (bool) ($data['is_subscription'] ?? false),
                'is_manufacturable' => (bool) ($data['is_manufacturable'] ?? false),
            ]);
            if (! array_key_exists('default_fulfillment_profile', $data) || $data['default_fulfillment_profile'] === null) {
                $data['default_fulfillment_profile'] = FulfillmentProfileCatalog::defaultForFlags([
                    'is_service' => (bool) ($data['is_service'] ?? false),
                    'is_digital' => (bool) ($data['is_digital'] ?? false),
                    'is_license' => (bool) ($data['is_license'] ?? false),
                    'is_subscription' => (bool) ($data['is_subscription'] ?? false),
                ]);
            }
            FulfillmentProfileCatalog::assertValid(
                isset($data['default_fulfillment_profile']) ? (int) $data['default_fulfillment_profile'] : null
            );
            if (array_key_exists('base_uom_code', $data) && $data['base_uom_code'] !== null) {
                $data['base_uom_code'] = ProductUomCatalog::normalize((string) $data['base_uom_code']);
            }
            ProductUomCatalog::assertValid($data['base_uom_code'] ?? null);
            if (array_key_exists('tax_category_code', $data) && $data['tax_category_code'] !== null) {
                $data['tax_category_code'] = ProductTaxCategoryCatalog::normalize((string) $data['tax_category_code']);
            }
            ProductTaxCategoryCatalog::assertValid($data['tax_category_code'] ?? null);
            $item = $this->service->createTemplate($data);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', mixed' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'قالب محصول ایجاد شد.', 'data' => $item], 201);
    }

    public function templatesShow(string $productTemplateId): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => 'incomplete upload aborted'], 500);
    }
}
