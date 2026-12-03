<?php

namespace App\Modules\Pricing\Controllers;

use App\Base\Controller;
use App\Modules\Pricing\Requests\AddPriceListItemRequest;
use App\Modules\Pricing\Requests\ResolvePriceRequest;
use App\Modules\Pricing\Requests\StorePriceListRequest;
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
        return response()->json([
            'status' => 'success',
            'data' => $this->service->listPriceLists($request->query('company_id')),
        ]);
    }

    public function store(StorePriceListRequest $request): JsonResponse
    {
        $list = $this->service->createPriceList($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'لیست قیمت ایجاد شد.',
            'data' => $list,
        ], 201);
    }

    public function addItem(string $priceListId, AddPriceListItemRequest $request): JsonResponse
    {
        $item = $this->service->addItem($priceListId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'قلم قیمت اضافه شد.',
            'data' => $item,
        ], 201);
    }

    public function resolve(ResolvePriceRequest $request): JsonResponse
    {
        $v = $request->validated();
        $result = $this->service->resolvePrice(
            $v['company_id'],
            $v['product_variant_id'],
            (float) ($v['qty'] ?? 1),
            $v['price_list_id'] ?? null,
            $v['uom_code'] ?? null,
        );

        return response()->json(['status' => 'success', 'data' => $result]);
    }
}
