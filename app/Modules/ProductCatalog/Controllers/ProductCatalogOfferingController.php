<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductOfferingMetadataPolicy;
use Illuminate\Http\JsonResponse;

class ProductCatalogOfferingController extends Controller
{
    public function metadataCatalogs(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductOfferingMetadataPolicy::catalogs(),
        ]);
    }
}
