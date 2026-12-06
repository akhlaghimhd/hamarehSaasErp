<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductCatalogSharePolicy;
use App\Modules\ProductCatalog\Services\ProductTemplateExtensionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogShareController extends Controller
{
    public function __construct(
        private readonly ProductTemplateExtensionService $extensions,
    ) {}

    public function modes(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductCatalogSharePolicy::modes(),
        ]);
    }

    public function markShared(string $productTemplateId): JsonResponse
    {
        try {
            $tpl = $this->extensions->markSharedMaster($productTemplateId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $tpl]);
    }

    public function listExtensions(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->extensions->listForShared($productTemplateId),
        ]);
    }

    public function createExtension(Request $request, string $productTemplateId): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'inherit_variants' => ['nullable', 'boolean'],
            'inherit_attributes' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $result = $this->extensions->createExtension($productTemplateId, $data);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $result], 201);
    }
}
