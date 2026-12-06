<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductCompanyScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogCompanyScopeController extends Controller
{
    public function __construct(
        private readonly ProductCompanyScopeService $scopes,
    ) {}

    public function index(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->scopes->listForTemplate($productTemplateId),
        ]);
    }

    public function sync(Request $request, string $productTemplateId): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'integer', 'in:1,2'],
            'company_ids' => ['nullable', 'array'],
            'company_ids.*' => ['uuid'],
        ]);

        try {
            $list = $this->scopes->sync(
                $productTemplateId,
                $data['company_ids'] ?? [],
                (int) $data['mode']
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $list]);
    }
}
