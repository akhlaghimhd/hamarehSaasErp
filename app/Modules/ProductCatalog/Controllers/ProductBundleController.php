<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductBundleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductBundleController extends Controller
{
    public function __construct(
        private readonly ProductBundleService $service,
    ) {}

    public function index(string $productTemplateId): JsonResponse
    {
        try {
            $data = $this->service->listComponents($productTemplateId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $data]);
    }

    public function expand(string $productTemplateId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qty' => ['nullable', 'numeric', 'gt:0'],
            'include_optional' => ['nullable', 'boolean'],
        ]);

        try {
            $data = $this->service->expand(
                $productTemplateId,
                isset($validated['qty']) ? (float) $validated['qty'] : 1.0,
                array_key_exists('include_optional', $validated)
                    ? (bool) $validated['include_optional']
                    : true,
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function sync(string $productTemplateId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'components' => ['required', 'array'],
            'components.*.component_variant_id' => ['required', 'uuid'],
            'components.*.qty' => ['nullable', 'numeric', 'gt:0'],
            'components.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'components.*.is_optional' => ['nullable', 'boolean'],
        ]);

        try {
            $data = $this->service->syncComponents(
                $productTemplateId,
                $validated['components']
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'اجزای باندل ذخیره شد.',
            'data' => $data,
        ]);
    }
}
