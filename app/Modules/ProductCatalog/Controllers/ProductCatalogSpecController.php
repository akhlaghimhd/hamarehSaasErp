<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductTemplateSpecService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogSpecController extends Controller
{
    public function __construct(
        private readonly ProductTemplateSpecService $specs,
    ) {}

    public function index(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->specs->listForTemplate($productTemplateId),
        ]);
    }

    public function sync(Request $request, string $productTemplateId): JsonResponse
    {
        $data = $request->validate([
            'specs' => ['required', 'array'],
            'specs.*.product_attribute_id' => ['required', 'uuid'],
            'specs.*.product_attribute_value_id' => ['nullable', 'uuid'],
            'specs.*.free_text_value' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $list = $this->specs->sync($productTemplateId, $data['specs']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $list]);
    }
}
