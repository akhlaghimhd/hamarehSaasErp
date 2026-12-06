<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductMediaPolicy;
use Illuminate\Http\JsonResponse;

class ProductCatalogMediaController extends Controller
{
    public function catalog(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductMediaPolicy::catalog(),
        ]);
    }
}
