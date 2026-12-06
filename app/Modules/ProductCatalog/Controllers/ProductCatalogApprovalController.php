<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductApprovalPolicy;
use App\Modules\ProductCatalog\Services\ProductApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogApprovalController extends Controller
{
    public function __construct(
        private readonly ProductApprovalService $approvals,
    ) {}

    public function statuses(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ProductApprovalPolicy::statuses(),
        ]);
    }

    public function requestApproval(Request $request, string $productTemplateId): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        try {
            $tpl = $this->approvals->requestApproval($productTemplateId, $data['note'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $tpl]);
    }

    public function approve(Request $request, string $productTemplateId): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        try {
            $tpl = $this->approvals->approve($productTemplateId, $data['note'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $tpl]);
    }

    public function reject(Request $request, string $productTemplateId): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        try {
            $tpl = $this->approvals->reject($productTemplateId, $data['note'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $tpl]);
    }
}
