<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductPlanningPolicy;
use Illuminate\Http\JsonResponse;

class ProductCatalogPlanningController extends Controller
{
    public function strategies(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductPlanningPolicy::strategies(),
        ]);
    }
}
