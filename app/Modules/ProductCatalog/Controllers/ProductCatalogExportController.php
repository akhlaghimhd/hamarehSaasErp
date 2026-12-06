<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductCatalogExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductCatalogExportController extends Controller
{
    public function __construct(
        private readonly ProductCatalogExportService $export,
    ) {}

    public function templatesCsv(Request $request): StreamedResponse
    {
        return $this->export->templatesCsv([
            'q' => $request->query('q'),
            'product_category_id' => $request->query('product_category_id'),
            'lifecycle_status' => $request->query('lifecycle_status'),
            'is_active' => $request->query('is_active'),
        ]);
    }
}
