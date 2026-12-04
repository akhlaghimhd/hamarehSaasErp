<?php

namespace App\Modules\Pricing\Controllers;

use App\Base\Controller;
use App\Modules\Pricing\Requests\AddPriceListItemRequest;
use App\Modules\Pricing\Requests\ResolvePriceRequest;
use App\Modules\Pricing\Requests\StorePriceListRequest;
use App\Modules\Pricing\Requests\UpdatePriceListRequest;
use App\Modules\Pricing\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PricingController extends Controller
{
    public function __construct(private readonly PricingService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $companyId = $request->query('company_id');
        if (! is_string($companyId) || $companyId === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'پارامتر company_id برای فهرست لیست قیمت الزامی است.',
            ], 422);
        }

        $onlyTrashed = filter_var($request->query('only_trashed'), FILTER_VALIDATE_BOOLEAN);

        try {
            $data = $this->service->listPriceLists($companyId, $onlyTrashed);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function store(StorePriceListRequest $request): JsonResponse
    {
        try {
            $list = $this->service->createPriceList($request->validated());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'لیست قیمت ایجاد شد.',
            'data' => $list,
        ], 201);
    }

    public function update(string $priceListId, UpdatePriceListRequest $request): JsonResponse
    {
        try {
            $list = $this->service->updatePriceList($priceListId, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'لیست قیمت یافت نشد.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'لیست قیمت به‌روزرسانی شد.',
            'data' => $list,
        ]);
    }

    public function destroy(string $priceListId): JsonResponse
    {
        try {
            $this->service->softDeletePriceList($priceListId);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'لیست قیمت یافت نشد.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'لیست قیمت به سطل حذف منتقل شد.',
        ]);
    }

    public function restore(string $priceListId): JsonResponse
    {
        try {
            $list = $this->service->restorePriceList($priceListId);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'لیست حذف‌شده یافت نشد.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'لیست قیمت بازیابی شد.',
            'data' => $list,
        ]);
    }

    public function items(string $priceListId, Request $request): JsonResponse
    {
        $variantIds = $request->query('product_variant_ids');
        $filter = null;
        if (is_string($variantIds) && $variantIds !== '') {
            $filter = array_values(array_filter(array_map('trim', explode(',', $variantIds))));
        } elseif (is_array($variantIds)) {
            $filter = array_values(array_filter(array_map('strval', $variantIds)));
        }

        $templateId = $request->query('product_template_id');
        $productTemplateId = is_string($templateId) && $templateId !== '' ? $templateId : null;

        try {
            $data = $this->service->listItems($priceListId, $filter, $productTemplateId);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'لیست قیمت یافت نشد.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function addItem(string $priceListId, AddPriceListItemRequest $request): JsonResponse
    {
        try {
            $item = $this->service->addItem($priceListId, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'قلم قیمت ذخیره شد.',
            'data' => $item,
        ], 201);
    }

    public function resolve(ResolvePriceRequest $request): JsonResponse
    {
        $v = $request->validated();
        try {
            $result = $this->service->resolvePrice(
                $v['company_id'],
                $v['product_variant_id'],
                (float) ($v['qty'] ?? 1),
                $v['price_list_id'] ?? null,
                $v['uom_code'] ?? null,
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $result]);
    }
}
