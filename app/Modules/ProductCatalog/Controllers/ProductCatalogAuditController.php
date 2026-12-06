<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Models\ProductChangeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogAuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = ProductChangeLog::query()->orderByDesc('created_at');

        if ($request->filled('entity_type')) {
            $q->where('entity_type', $request->query('entity_type'));
        }
        if ($request->filled('entity_id')) {
            $q->where('entity_id', $request->query('entity_id'));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $page = $q->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }
}
