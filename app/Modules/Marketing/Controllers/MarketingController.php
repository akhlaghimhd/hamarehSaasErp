<?php

namespace App\Modules\Marketing\Controllers;

use App\Base\Controller;
use App\Modules\Marketing\Services\MarketingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MarketingController extends Controller
{
    public function __construct(private readonly MarketingService $service)
    {
    }

    public function storeSource(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'منبع سرنخ ایجاد شد.',
            'data' => $this->service->createSource($data),
        ], 201);
    }

    public function storeStage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'sort_order' => ['nullable', 'integer'],
            'is_won' => ['sometimes', 'boolean'],
            'is_lost' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'مرحله پایپ‌لاین ایجاد شد.',
            'data' => $this->service->createStage($data),
        ], 201);
    }

    public function storeLead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'display_name' => ['required', 'string', 'max:200'],
            'pipeline_stage_id' => ['required', 'uuid'],
            'organization_name' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:50'],
            'lead_source_id' => ['nullable', 'uuid'],
            'owner_user_id' => ['nullable', 'uuid'],
            'owner_channel_partner_id' => ['nullable', 'uuid'],
            'product_variant_id' => ['nullable', 'uuid'],
            'product_category_id' => ['nullable', 'uuid'],
            'estimated_value' => ['nullable', 'numeric'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'سرنخ ایجاد شد.',
            'data' => $this->service->createLead($data),
        ], 201);
    }

    public function moveStage(string $id, Request $request): JsonResponse
    {
        $data = $request->validate([
            'pipeline_stage_id' => ['required', 'uuid'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'مرحله سرنخ به‌روز شد.',
            'data' => $this->service->moveStage($id, $data['pipeline_stage_id']),
        ]);
    }

    public function addActivity(string $id, Request $request): JsonResponse
    {
        $data = $request->validate([
            'activity_type' => ['required', 'string', 'max:50'],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string'],
            'performed_by' => ['nullable', 'uuid'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'فعالیت ثبت شد.',
            'data' => $this->service->addActivity($id, $data),
        ], 201);
    }

    public function indexLeads(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->service->listLeads(
                $request->query('company_id'),
                $request->query('owner_channel_partner_id'),
            ),
        ]);
    }

    public function qualify(string $id): JsonResponse
    {
        try {
            $lead = $this->service->qualifyForSales($id);
        } catch (\InvalidArgumentException $e) {
            throw new ConflictHttpException($e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'سرنخ برای فروش تأیید شد.',
            'data' => $lead,
        ]);
    }
}
