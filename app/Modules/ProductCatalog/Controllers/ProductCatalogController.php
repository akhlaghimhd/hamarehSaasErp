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
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'قالب محصول ایجاد شد.', 'data' => $item], 201);
    }

    public function templatesShow(string $productTemplateId): JsonResponse
    {
        $item = $this->service->getTemplate($productTemplateId);

        if ($item === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'قالب محصول یافت نشد.',
            ], 404);
        }

        $payload = $item->toArray();
        $payload['default_fulfillment_profile_label'] = FulfillmentProfileCatalog::label(
            $item->default_fulfillment_profile !== null ? (int) $item->default_fulfillment_profile : null
        );
        $payload['default_fulfillment_profile_code'] = FulfillmentProfileCatalog::code(
            $item->default_fulfillment_profile !== null ? (int) $item->default_fulfillment_profile : null
        );

        return response()->json(['status' => 'success', 'data' => $payload]);
    }

    public function templatesUpdate(string $productTemplateId, UpdateProductTemplateRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $existing = $this->service->getTemplate($productTemplateId);
            if ($existing === null) {
                return response()->json(['status' => 'error', 'message' => 'قالب محصول یافت نشد.'], 404);
            }
            $mfg = array_key_exists('is_manufacturable', $data) ? (bool) $data['is_manufacturable'] : (bool) ($existing->is_manufacturable ?? false);
            $life = array_key_exists('lifecycle_status', $data) ? (int) $data['lifecycle_status'] : (int) ($existing->lifecycle_status ?? 1);
            ProductTemplateFlagPolicy::assertEffectiveFlags([
                'is_stockable' => array_key_exists('is_stockable', $data) ? (bool) $data['is_stockable'] : (bool) $existing->is_stockable,
                'is_service' => array_key_exists('is_service', $data) ? (bool) $data['is_service'] : (bool) ($existing->is_service ?? false),
                'is_digital' => array_key_exists('is_digital', $data) ? (bool) $data['is_digital'] : (bool) ($existing->is_digital ?? false),
                'is_license' => array_key_exists('is_license', $data) ? (bool) $data['is_license'] : (bool) ($existing->is_license ?? false),
                'is_subscription' => array_key_exists('is_subscription', $data) ? (bool) $data['is_subscription'] : (bool) ($existing->is_subscription ?? false),
                'is_manufacturable' => $mfg,
            ]);
            ManufacturableBomGate::assertAllowsActiveManufacturable($productTemplateId, $mfg, $life);
            if (array_key_exists('base_uom_code', $data) && $data['base_uom_code'] !== null) {
                $data['base_uom_code'] = ProductUomCatalog::normalize((string) $data['base_uom_code']);
                ProductUomCatalog::assertValid($data['base_uom_code']);
            }
            if (array_key_exists('tax_category_code', $data) && $data['tax_category_code'] !== null) {
                $data['tax_category_code'] = ProductTaxCategoryCatalog::normalize((string) $data['tax_category_code']);
                ProductTaxCategoryCatalog::assertValid($data['tax_category_code']);
            }
            $item = $this->service->updateTemplate($productTemplateId, $data);
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 409) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 409);
            }
            throw $e;
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'قالب محصول به‌روز شد.', 'data' => $item]);
    }

    public function templatesDestroy(string $productTemplateId): JsonResponse
    {
        try {
            $this->service->deleteTemplate($productTemplateId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'قالب محصول حذف شد.']);
    }

    public function templatesRestore(string $productTemplateId): JsonResponse
    {
        try {
            $item = $this->service->restoreTemplate($productTemplateId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'قالب محصول بازیابی شد.', 'data' => $item]);
    }

    public function templatesForceDestroy(string $productTemplateId): JsonResponse
    {
        try {
            $this->service->forceDeleteTemplate($productTemplateId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'قالب محصول برای همیشه حذف شد.']);
    }

    public function variantsIndex(Request $request): JsonResponse
    {
        $templateId = $request->query('product_template_id');
        $onlyTrashed = $request->boolean('only_trashed');
        $withAttributes = $request->boolean('with_attributes', true);
        $items = $this->service->listVariants(
            is_string($templateId) ? $templateId : null,
            $onlyTrashed,
            $withAttributes
        );

        return response()->json(['status' => 'success', 'data' => $items]);
    }

    public function variantsStore(string $productTemplateId, StoreProductVariantRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $template = $this->service->getTemplate($productTemplateId);
            if ($template === null) {
                return response()->json(['status' => 'error', 'message' => 'قالب محصول یافت نشد.'], 404);
            }
            ProductTemplateFlagPolicy::assertVariantTrackingAllowed(
                (bool) ($template->is_stockable ?? true),
                (bool) ($template->is_service ?? false),
                (bool) ($template->is_digital ?? false),
                (bool) ($template->is_license ?? false),
                (bool) ($data['requires_batch'] ?? false),
                (bool) ($data['requires_serial'] ?? false),
            );
            $item = $this->service->createVariant($productTemplateId, $data);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'واحد فروش ایجاد شد.', 'data' => $item], 201);
    }

    public function variantsUpdate(string $productVariantId, UpdateProductVariantRequest $request): JsonResponse
    {
        try {
            $item = $this->service->updateVariant($productVariantId, $request->validated());
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 409) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 409);
            }
            throw $e;
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'واحد فروش به‌روز شد.', 'data' => $item]);
    }

    public function variantsDestroy(string $productVariantId): JsonResponse
    {
        try {
            $this->service->deleteVariant($productVariantId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'واحد فروش حذف شد.']);
    }

    public function variantsRestore(string $productVariantId): JsonResponse
    {
        $item = $this->service->restoreVariant($productVariantId);

        return response()->json(['status' => 'success', 'message' => 'واحد فروش بازیابی شد.', 'data' => $item]);
    }

    public function variantsForceDestroy(string $productVariantId): JsonResponse
    {
        try {
            $this->service->forceDeleteVariant($productVariantId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'واحد فروش برای همیشه حذف شد.']);
    }

    public function attributesIndex(Request $request): JsonResponse
    {
        try {
            $onlyTrashed = $request->boolean('only_trashed');
            $data = $this->attributeService->listAttributes(true, $onlyTrashed);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'بارگذاری ویژگی‌ها ناموفق بود.',
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function attributesStore(StoreProductAttributeRequest $request): JsonResponse
    {
        try {
            $attr = $this->attributeService->createAttribute($request->validated());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'ویژگی ایجاد شد.',
            'data' => $attr->load('values'),
        ], 201);
    }

    public function attributeValuesStore(string $productAttributeId, StoreProductAttributeValueRequest $request): JsonResponse
    {
        try {
            $val = $this->attributeService->createAttributeValue($productAttributeId, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'مقدار ویژگی ایجاد شد.',
            'data' => $val,
        ], 201);
    }

    public function attributesUpdate(string $productAttributeId, UpdateProductAttributeRequest $request): JsonResponse
    {
        try {
            $attr = $this->attributeService->updateAttribute($productAttributeId, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'ویژگی به‌روز شد.',
            'data' => $attr,
        ]);
    }

    public function attributesDestroy(string $productAttributeId): JsonResponse
    {
        try {
            $this->attributeService->deleteAttribute($productAttributeId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'ویژگی حذف شد.',
        ]);
    }

    public function attributesRestore(string $productAttributeId): JsonResponse
    {
        try {
            $attr = $this->attributeService->restoreAttribute($productAttributeId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'ویژگی بازیابی شد.',
            'data' => $attr,
        ]);
    }

    public function attributesForceDestroy(string $productAttributeId): JsonResponse
    {
        try {
            $this->attributeService->forceDeleteAttribute($productAttributeId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'ویژگی برای همیشه حذف شد.',
        ]);
    }

    public function attributeValuesDestroy(string $productAttributeId, string $productAttributeValueId): JsonResponse
    {
        try {
            $this->attributeService->deleteAttributeValue($productAttributeId, $productAttributeValueId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'مقدار ویژگی حذف شد.',
        ]);
    }

    public function templateMatrixShow(string $productTemplateId): JsonResponse
    {
        try {
            $data = $this->attributeService->getTemplateMatrix($productTemplateId);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'بارگذاری ماتریس ویژگی ناموفق بود.',
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function templateMatrixUpdate(string $productTemplateId, SetTemplateAttributeMatrixRequest $request): JsonResponse
    {
        $data = $this->attributeService->setTemplateMatrix(
            $productTemplateId,
            $request->validated()['attributes']
        );

        return response()->json([
            'status' => 'success',
            'message' => 'ماتریس ویژگی قالب ذخیره شد.',
            'data' => $data,
        ]);
    }

    public function generateVariants(string $productTemplateId): JsonResponse
    {
        try {
            $result = $this->attributeService->generateVariants($productTemplateId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'تولید واحد فروش ناموفق بود.',
            ], 500);
        }

        $status = ((int) ($result['created'] ?? 0) > 0) ? 201 : 200;

        return response()->json([
            'status' => 'success',
            'message' => 'واحدهای فروش از ماتریس تولید شدند.',
            'data' => $result,
        ], $status);
    }

    public function comboExclusionsIndex(string $productTemplateId): JsonResponse
    {
        try {
            $data = $this->attributeService->listComboExclusions($productTemplateId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $data]);
    }

    public function comboExclusionsSync(string $productTemplateId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'exclusions' => ['required', 'array'],
            'exclusions.*.value_ids' => ['required', 'array', 'min:1'],
            'exclusions.*.value_ids.*' => ['uuid'],
            'exclusions.*.note' => ['nullable', 'string', 'max:255'],
        ]);
        try {
            $data = $this->attributeService->syncComboExclusions(
                $productTemplateId,
                $validated['exclusions']
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'محدودیت ترکیب‌ها ذخیره شد.',
            'data' => $data,
        ]);
    }

    public function templateCategoriesIndex(string $productTemplateId): JsonResponse
    {
        try {
            $data = $this->service->listTemplateCategories($productTemplateId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $data]);
    }

    public function templateCategoriesSync(string $productTemplateId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'categories' => ['required', 'array'],
            'categories.*.product_category_id' => ['required', 'uuid'],
            'categories.*.is_primary' => ['nullable', 'boolean'],
        ]);
        try {
            $data = $this->service->syncTemplateCategories(
                $productTemplateId,
                $validated['categories']
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'دسته‌های قالب ذخیره شد.',
            'data' => $data,
        ]);
    }
}
