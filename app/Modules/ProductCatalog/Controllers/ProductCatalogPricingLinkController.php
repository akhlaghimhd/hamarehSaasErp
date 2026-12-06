<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductPricingLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogPricingLinkController extends Controller
{
    public function __construct(
        private readonly ProductPricingLinkService $pricing,
    ) {}

    public function summary(Request $request, string $productTemplateId): JsonResponse
    {
        $companyId = $request->query('company_id');

        return response()->json([
            'status' => 'success',
            'data' => $this->pricing->summaryForTemplate(
                $productTemplateId,
                is_string($companyId) && $companyId !== '' ? $companyId : null
            ),
        ]);
    }

    public function lines(Request $request, string $productTemplateId): JsonResponse
    {
        $companyId = $request->query('company_id');

        return response()->json([
            'status' => 'success',
            'data' => $this->pricing->listPriceLinesForTemplate(
                $productTemplateId,
                is_string($companyId) && $companyId !== '' ? $companyId : null
            ),
        ]);
    }

    public function quantityBreaks(Request $request, string $productTemplateId): JsonResponse
    {
        $companyId = $request->query('company_id');

        return response()->json([
            'status' => 'success',
            'data' => $this->pricing->quantityBreakMatrixForTemplate(
                $productTemplateId,
                is_string($companyId) && $companyId !== '' ? $companyId : null
            ),
        ]);
    }
}
