<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductVariantCompanyOverlayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogCompanyOverlayController extends Controller
{
    public function __construct(
        private readonly ProductVariantCompanyOverlayService $overlays,
    ) {}

    public function index(string $productVariantId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->overlays->listForVariant($productVariantId),
        ]);
    }

    public function upsert(Request $request, string $productVariantId): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'local_sku' => ['nullable', 'string', 'max:80'],
            'local_barcode' => ['nullable', 'string', 'max:80'],
            'local_name' => ['nullable', 'string', 'max:200'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $row = $this->overlays->upsert($productVariantId, $data);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $row], 201);
    }

    public function destroy(string $productVariantId, string $companyId): JsonResponse
    {
        try {
            $this->overlays->delete($productVariantId, $companyId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'overlay حذف شد.']);
    }

    public function resolve(Request $request, string $productVariantId): JsonResponse
    {
        $companyId = $request->query('company_id');

        return response()->json([
            'status' => 'success',
            'data' => $this->overlays->resolveEffective(
                $productVariantId,
                is_string($companyId) && $companyId !== '' ? $companyId : null
            ),
        ]);
    }
}
