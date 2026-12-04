<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Requests\SetTemplateAttributeMatrixRequest;
use App\Modules\ProductCatalog\Requests\StoreProductAttributeRequest;
use App\Modules\ProductCatalog\Requests\StoreProductAttributeValueRequest;
use App\Modules\ProductCatalog\Requests\StoreProductCategoryRequest;
use App\Modules\ProductCatalog\Requests\StoreProductTemplateRequest;
use App\Modules\ProductCatalog\Requests\StoreProductVariantRequest;
use App\Modules\ProductCatalog\Requests\UpdateProductCategoryRequest;
use App\Modules\ProductCatalog\Requests\UpdateProductTemplateRequest;
use App\Modules\ProductCatalog\Requests\UpdateProductVariantRequest;
use App\Modules\ProductCatalog\Services\ProductAttributeService;
use App\Modules\ProductCatalog\Services\ProductCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogController extends Controller
{
    public function __construct(
        private readonly ProductCatalogService $service,
        private readonly ProductAttributeService $attributeService,
    ) {
    }

    public function categoriesIndex(Request $request): JsonResponse
    {
        $onlyTrashed = in_array(strtolower((string) $request->query('membership', '')), ['deleted', 'trashed'], true);

        return response()->json([
            'status' => 'success',
            'data' => $this->service->listCategories($onlyTrashed),
        ]);
    }

    public function categoriesStore(StoreProductCategoryRequest $request): JsonResponse
    {
        $category = $this->service->createCategory($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'دسته‌بندی ایجاد شد.',
            'data' => $category,
        ], 201);
    }

    public function categoriesUpdate(string $productCategoryId, UpdateProductCategoryRequest $request): JsonResponse
    {
        $category = $this->service->updateCategory($productCategoryId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'دسته‌بندی به‌روزرسانی شد.',
            'data' => $category,
        ]);
    }

    public function categoriesDestroy(string $productCategoryId): JsonResponse
    {
        $this->service->deleteCategory($productCategoryId);

        return response()->json([
            'status' => 'success',
            'message' => 'دسته‌بندی حذف شد.',
        ]);
    }

    public function templatesIndex(Request $request): JsonResponse
    {
        $onlyTrashed = in_array(strtolower((string) $request->query('membership', '')), ['deleted', 'trashed'], true);

        return response()->json([
            'status' => 'success',
            'data' => $this->service->listTemplates($onlyTrashed),
        ]);
    }

    public function templatesShow(string $productTemplateId): JsonResponse
    {
        $template = $this->service->getTemplate($productTemplateId, true);
        if (! $template) {
            return response()->json(['status' => 'error', 'message' => 'قالب محصول یافت نشد.'], 404);
        }

        return response()->json(['status' => 'success', 'data' => $template]);
    }

    public function templatesStore(StoreProductTemplateRequest $request): JsonResponse
    {
        $template = $this->service->createTemplate($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'قالب محصول ایجاد شد.',
            'data' => $template,
        ], 201);
    }

    public function templatesUpdate(string $productTemplateId, UpdateProductTemplateRequest $request): JsonResponse
    {
        $template = $this->service->updateTemplate($productTemplateId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'قالب محصول به‌روزرسانی شد.',
            'data' => $template,
        ]);
    }

    public function templatesDestroy(string $productTemplateId): JsonResponse
    {
        $this->service->deleteTemplate($productTemplateId);

        return response()->json([
            'status' => 'success',
            'message' => 'قالب محصول حذف شد.',
        ]);
    }

    public function variantsIndex(Request $request): JsonResponse
    {
        $templateId = $request->query('product_template_id');

        return response()->json([
            'status' => 'success',
            'data' => $this->service->listVariants($templateId ? (string) $templateId : null),
        ]);
    }

    public function variantsStore(string $productTemplateId, StoreProductVariantRequest $request): JsonResponse
    {
        $variant = $this->service->createVariant($productTemplateId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Variant ایجاد شد.',
            'data' => $variant,
        ], 201);
    }

    public function variantsUpdate(string $productVariantId, UpdateProductVariantRequest $request): JsonResponse
    {
        $variant = $this->service->updateVariant($productVariantId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Variant به‌روزرسانی شد.',
            'data' => $variant,
        ]);
    }

    public function variantsDestroy(string $productVariantId): JsonResponse
    {
        $this->service->deleteVariant($productVariantId);

        return response()->json([
            'status' => 'success',
            'message' => 'Variant حذف شد.',
        ]);
    }

    public function attributesIndex(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->attributeService->listAttributes(true),
        ]);
    }

    public function attributesStore(StoreProductAttributeRequest $request): JsonResponse
    {
        $attr = $this->attributeService->createAttribute($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'ویژگی ایجاد شد.',
            'data' => $attr,
        ], 201);
    }

    public function attributeValuesStore(string $productAttributeId, StoreProductAttributeValueRequest $request): JsonResponse
    {
        $val = $this->attributeService->createAttributeValue($productAttributeId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'مقدار ویژگی ایجاد شد.',
            'data' => $val,
        ], 201);
    }

    public function templateMatrixShow(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->attributeService->getTemplateMatrix($productTemplateId),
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
        $result = $this->attributeService->generateVariants($productTemplateId);

        return response()->json([
            'status' => 'success',
            'message' => sprintf(
                '%d واحد فروش ساخته شد (%d از قبل موجود بود).',
                $result['created'],
                $result['skipped']
            ),
            'data' => $result,
        ], 201);
    }
}
