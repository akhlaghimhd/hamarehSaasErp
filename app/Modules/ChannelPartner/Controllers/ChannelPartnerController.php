<?php

namespace App\Modules\ChannelPartner\Controllers;

use App\Base\Controller;
use App\Modules\ChannelPartner\Services\ChannelPartnerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChannelPartnerController extends Controller
{
    public function __construct(private readonly ChannelPartnerService $service)
    {
    }

    public function storePartner(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'ownership_type' => ['nullable', 'integer'],
            'status' => ['nullable', 'integer'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
            'business_partner_id' => ['nullable', 'uuid'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'شریک کانال ایجاد شد.',
            'data' => $this->service->createPartner($data),
        ], 201);
    }

    public function storeAgreement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel_partner_id' => ['required', 'uuid'],
            'principal_company_id' => ['required', 'uuid'],
            'agreement_number' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'commission_earning_event' => ['nullable', 'string', 'max:50'],
            'can_own_leads' => ['sometimes', 'boolean'],
            'can_sell' => ['sometimes', 'boolean'],
            'can_hold_stock' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'قرارداد کانال ایجاد شد.',
            'data' => $this->service->createAgreement($data),
        ], 201);
    }

    public function storeCommissionRule(string $agreementId, Request $request): JsonResponse
    {
        $data = $request->validate([
            'revenue_type' => ['nullable', 'string', 'max:50'],
            'commission_type' => ['required', 'integer', 'in:1,2'],
            'commission_value' => ['required', 'numeric', 'gte:0'],
            'calculation_basis' => ['nullable', 'string', 'max:50'],
            'minimum_amount' => ['nullable', 'numeric'],
            'maximum_amount' => ['nullable', 'numeric'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'قانون کمیسیون ثبت شد.',
            'data' => $this->service->addCommissionRule($agreementId, $data),
        ], 201);
    }

    public function calculateCommission(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agreement_id' => ['required', 'uuid'],
            'source_type' => ['required', 'string', 'max:50'],
            'source_id' => ['required', 'uuid'],
            'base_amount' => ['required', 'numeric', 'gt:0'],
            'currency_id' => ['nullable', 'uuid'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'کمیسیون محاسبه شد.',
            'data' => $this->service->calculateCommission($data),
        ], 201);
    }
}
