<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductKindPolicy;
use Illuminate\Http\JsonResponse;

class ProductCatalogKindController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductKindPolicy::all(),
        ]);
    }
}
