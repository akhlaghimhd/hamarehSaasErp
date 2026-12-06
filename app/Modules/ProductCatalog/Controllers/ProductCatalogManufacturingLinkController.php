<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductManufacturingLinkService;
use Illuminate\Http\JsonResponse;

class ProductCatalogManufacturingLinkController extends Controller
{
    public function __construct(
        private readonly ProductManufacturingLinkService $mfg,
    ) {}

    public function summary(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->mfg->summaryForTemplate($productTemplateId),
        ]);
    }

    public function bomVersions(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->mfg->listBomVersionsForTemplate($productTemplateId),
        ]);
    }

    public function bomComponents(string $bomId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->mfg->listBomComponents($bomId),
        ]);
    }

    public function productionOrders(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->mfg->listProductionOrdersWithRouting($productTemplateId),
        ]);
    }
}
