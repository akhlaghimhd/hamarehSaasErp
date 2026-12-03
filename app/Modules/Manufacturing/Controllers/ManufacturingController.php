<?php

namespace App\Modules\Manufacturing\Controllers;

use App\Base\Controller;
use App\Modules\Manufacturing\Services\ManufacturingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ManufacturingController extends Controller
{
    public function __construct(private readonly ManufacturingService $service)
    {
    }

    public function storeBom(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'finished_variant_id' => ['required', 'uuid'],
            'version_code' => ['required', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'integer'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.component_variant_id' => ['required', 'uuid'],
            'components.*.quantity' => ['required', 'numeric', 'gt:0'],
            'components.*.uom_code' => ['required', 'string', 'max:20'],
            'components.*.scrap_percent' => ['nullable', 'numeric', 'gte:0'],
            'components.*.sort_order' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'BOM ایجاد شد.',
            'data' => $this->service->createBom($data),
        ], 201);
    }

    public function storeWorkCenter(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'مرکز کار ایجاد شد.',
            'data' => $this->service->createWorkCenter($data),
        ], 201);
    }

    public function storeProductionOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'finished_variant_id' => ['required', 'uuid'],
            'bom_id' => ['nullable', 'uuid'],
            'warehouse_id' => ['nullable', 'uuid'],
            'qty_planned' => ['required', 'numeric', 'gt:0'],
            'order_number' => ['nullable', 'string', 'max:100'],
            'source_document_type' => ['nullable', 'string', 'max:50'],
            'source_document_id' => ['nullable', 'uuid'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'سفارش تولید ایجاد شد.',
            'data' => $this->service->createProductionOrder($data),
        ], 201);
    }

    public function releaseProductionOrder(string $id, Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['nullable', 'uuid'],
        ]);

        try {
            $order = $this->service->releaseProductionOrder($id, $data);
        } catch (\InvalidArgumentException $e) {
            throw new ConflictHttpException($e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'سفارش تولید منتشر و مواد رزرو شد.',
            'data' => $order,
        ]);
    }

    public function completeProductionOrder(string $id, Request $request): JsonResponse
    {
        $data = $request->validate([
            'qty_completed' => ['nullable', 'numeric', 'gt:0'],
            'location_id' => ['nullable', 'uuid'],
        ]);

        try {
            $order = $this->service->completeProductionOrder($id, $data);
        } catch (\InvalidArgumentException $e) {
            throw new ConflictHttpException($e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'سفارش تولید تکمیل شد؛ مواد مصرف و محصول نهایی وارد موجودی شد.',
            'data' => $order,
        ]);
    }
}
