<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductCatalogImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogImportController extends Controller
{
    public function __construct(
        private readonly ProductCatalogImportService $import,
    ) {}

    public function templatesCsv(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'update_existing' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $this->import->importTemplatesCsv(
                $request->file('file'),
                $request->boolean('update_existing', true)
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'درون‌ریزی CSV انجام شد.',
            'data' => $result,
        ]);
    }
}
