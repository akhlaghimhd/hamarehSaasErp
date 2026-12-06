<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductTemplateTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogTranslationController extends Controller
{
    public function __construct(
        private readonly ProductTemplateTranslationService $translations,
    ) {}

    public function index(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->translations->listForTemplate($productTemplateId),
        ]);
    }

    public function sync(Request $request, string $productTemplateId): JsonResponse
    {
        $data = $request->validate([
            'translations' => ['required', 'array'],
            'translations.*.locale' => ['required', 'string', 'max:16'],
            'translations.*.name' => ['required', 'string', 'max:200'],
            'translations.*.description' => ['nullable', 'string'],
            'translations.*.short_description' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $list = $this->translations->sync($productTemplateId, $data['translations']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $list]);
    }
}
