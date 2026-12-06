<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductValuationMethodCatalog;
use Illuminate\Http\JsonResponse;

class ProductCatalogValuationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductValuationMethodCatalog::all(),
        ]);
    }
}
