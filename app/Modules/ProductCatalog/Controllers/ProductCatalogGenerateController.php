<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Context\TenantContext;
use App\Base\Controller;
use App\Modules\ProductCatalog\Jobs\GenerateVariantsJob;
use App\Modules\ProductCatalog\Services\ProductAttributeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * generate-variants with B05 defaults + B03 partial/async options.
 */
class ProductCatalogGenerateController extends Controller
{
    public function __construct(
        private readonly ProductAttributeService $attributeService,
    ) {}

    public function generate(string $productTemplateId, Request $request): JsonResponse
    {
        $options = [
            'barcode_from_sku' => $request->boolean('barcode_from_sku'),
            'min_order_qty' => $request->input('min_order_qty'),
            'order_multiple' => $request->input('order_multiple'),
            'weight_net' => $request->input('weight_net'),
            'weight_gross' => $request->input('weight_gross'),
            'weight_uom_code' => $request->input('weight_uom_code'),
            'max_combos' => $request->input('max_combos'),
            'offset' => $request->input('offset'),
            'limit' => $request->input('limit'),
        ];

        $async = $request->boolean('async');

        if ($async) {
            $tenantId = TenantContext::getInstance()->getTenantId();
            if (! $tenantId) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'بافت tenant تنظیم نشده است.',
                ], 422);
            }

            GenerateVariantsJob::dispatch(
                (string) $tenantId,
                $productTemplateId,
                $options,
                Auth::id() ? (string) Auth::id() : null
            );

            return response()->json([
                'status' => 'success',
                'message' => 'تولید واحد فروش در صف قرار گرفت.',
                'data' => [
                    'queued' => true,
                    'product_template_id' => $productTemplateId,
                    'options' => [
                        'offset' => $options['offset'],
                        'limit' => $options['limit'],
                        'max_combos' => $options['max_combos'],
                    ],
                ],
            ], 202);
        }

        try {
            $result = $this->attributeService->generateVariants($productTemplateId, $options);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'تولید واحد فروش ناموفق بود.',
            ], 500);
        }

        $status = ((int) ($result['created'] ?? 0) > 0) ? 201 : 200;

        return response()->json([
            'status' => 'success',
            'message' => 'واحدهای فروش از ماتریس تولید شدند.',
            'data' => $result,
        ], $status);
    }
}
