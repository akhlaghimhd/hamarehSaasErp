<?php

namespace App\Modules\Inventory\Controllers;

use App\Base\Controller;
use App\Modules\Inventory\Requests\PostMovementRequest;
use App\Modules\Inventory\Requests\StoreLocationRequest;
use App\Modules\Inventory\Requests\StoreWarehouseRequest;
use App\Modules\Inventory\Requests\UpdateWarehouseRequest;
use App\Modules\Inventory\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $service
    ) {
    }

    public function warehousesIndex(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->service->listWarehouses($request->query('company_id')),
        ]);
    }

    public function warehousesStore(StoreWarehouseRequest $request): JsonResponse
    {
        $wh = $this->service->createWarehouse($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'انبار ایجاد شد.',
            'data' => $wh,
        ], 201);
    }

    public function warehousesUpdate(string $warehouseId, UpdateWarehouseRequest $request): JsonResponse
    {
        $wh = $this->service->updateWarehouse($warehouseId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'انبار به‌روزرسانی شد.',
            'data' => $wh,
        ]);
    }

    public function warehousesDestroy(string $warehouseId): JsonResponse
    {
        $this->service->deleteWarehouse($warehouseId);

        return response()->json([
            'status' => 'success',
            'message' => 'انبار حذف شد.',
        ]);
    }

    public function locationsIndex(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->service->listLocations($request->query('warehouse_id')),
        ]);
    }

    public function locationsStore(string $warehouseId, StoreLocationRequest $request): JsonResponse
    {
        $loc = $this->service->createLocation($warehouseId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'موقعیت انبار ایجاد شد.',
            'data' => $loc,
        ], 201);
    }

    public function stockIndex(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->service->listStockBalances([
                'company_id' => $request->query('company_id'),
                'warehouse_id' => $request->query('warehouse_id'),
                'product_variant_id' => $request->query('product_variant_id'),
            ]),
        ]);
    }

    public function movementsStore(PostMovementRequest $request): JsonResponse
    {
        $movement = $this->service->postMovement($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'حرکت موجودی ثبت و پست شد.',
            'data' => $movement,
        ], 201);
    }
}
