<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductUomCatalog;
use App\Modules\ProductCatalog\Services\ProductUomConversion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogUomController extends Controller
{
    public function convert(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qty' => ['required', 'numeric'],
            'from' => ['required', 'string', 'max:20'],
            'to' => ['required', 'string', 'max:20'],
        ]);

        try {
            $from = ProductUomCatalog::normalize($validated['from']);
            $to = ProductUomCatalog::normalize($validated['to']);
            ProductUomCatalog::assertValid($from);
            ProductUomCatalog::assertValid($to);
            $result = ProductUomConversion::convert((float) $validated['qty'], $from, $to);
            $factor = ProductUomConversion::factor($from, $to);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'qty' => (float) $validated['qty'],
                'from' => $from,
                'to' => $to,
                'result' => $result,
                'factor' => $factor,
            ],
        ]);
    }
}
