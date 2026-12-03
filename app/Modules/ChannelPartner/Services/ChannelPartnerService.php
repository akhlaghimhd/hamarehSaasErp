<?php

namespace App\Modules\ChannelPartner\Services;

use App\Base\Context\TenantContext;
use App\Modules\ChannelPartner\Models\ChannelAgreement;
use App\Modules\ChannelPartner\Models\ChannelCommission;
use App\Modules\ChannelPartner\Models\ChannelCommissionRule;
use App\Modules\ChannelPartner\Models\ChannelPartner;
use Illuminate\Support\Str;

class ChannelPartnerService
{
    public function createPartner(array $data): ChannelPartner
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        if (ChannelPartner::where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد شریک کانال تکراری است.');
        }

        return ChannelPartner::create([
            'channel_partner_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'code' => $data['code'],
            'name' => $data['name'],
            'ownership_type' => (int) ($data['ownership_type'] ?? 2),
            'status' => (int) ($data['status'] ?? 1),
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'business_partner_id' => $data['business_partner_id'] ?? null,
            'row_version' => 1,
        ]);
    }

    public function createAgreement(array $data): ChannelAgreement
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        ChannelPartner::where('channel_partner_id', $data['channel_partner_id'])->firstOrFail();

        return ChannelAgreement::create([
            'agreement_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'channel_partner_id' => $data['channel_partner_id'],
            'principal_company_id' => $data['principal_company_id'],
            'agreement_number' => $data['agreement_number'] ?? ('AGR-'.strtoupper(Str::random(8))),
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'payment_cycle' => $data['payment_cycle'] ?? null,
            'commission_earning_event' => $data['commission_earning_event'] ?? 'invoice',
            'status' => (int) ($data['status'] ?? 1),
            'description' => $data['description'] ?? null,
            'can_own_leads' => (bool) ($data['can_own_leads'] ?? false),
            'can_sell' => (bool) ($data['can_sell'] ?? true),
            'can_hold_stock' => (bool) ($data['can_hold_stock'] ?? false),
            'row_version' => 1,
        ]);
    }

    public function addCommissionRule(string $agreementId, array $data): ChannelCommissionRule
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        ChannelAgreement::where('agreement_id', $agreementId)->firstOrFail();

        return ChannelCommissionRule::create([
            'commission_rule_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'agreement_id' => $agreementId,
            'revenue_type' => $data['revenue_type'] ?? 'all',
            'commission_type' => (int) ($data['commission_type'] ?? 1),
            'commission_value' => $data['commission_value'],
            'calculation_basis' => $data['calculation_basis'] ?? null,
            'minimum_amount' => $data['minimum_amount'] ?? null,
            'maximum_amount' => $data['maximum_amount'] ?? null,
            'effective_from' => $data['effective_from'] ?? null,
            'effective_to' => $data['effective_to'] ?? null,
            'status' => 1,
            'row_version' => 1,
        ]);
    }

    /** Snapshot commission for a commercial event (P1). */
    public function calculateCommission(array $data): ChannelCommission
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $agreement = ChannelAgreement::where('agreement_id', $data['agreement_id'])->firstOrFail();

        $rule = ChannelCommissionRule::where('agreement_id', $agreement->agreement_id)
            ->where('status', 1)
            ->orderBy('created_at')
            ->first();

        if (! $rule) {
            throw new \InvalidArgumentException('قانون کمیسیون فعالی یافت نشد.');
        }

        $base = (float) $data['base_amount'];
        $type = (int) $rule->commission_type;
        $value = (float) $rule->commission_value;
        $amount = $type === 1 ? round($base * $value / 100, 4) : $value;

        if ($rule->minimum_amount !== null && $amount < (float) $rule->minimum_amount) {
            $amount = (float) $rule->minimum_amount;
        }
        if ($rule->maximum_amount !== null && $amount > (float) $rule->maximum_amount) {
            $amount = (float) $rule->maximum_amount;
        }

        return ChannelCommission::create([
            'commission_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'channel_partner_id' => $agreement->channel_partner_id,
            'agreement_id' => $agreement->agreement_id,
            'commission_rule_id' => $rule->commission_rule_id,
            'source_type' => $data['source_type'],
            'source_id' => $data['source_id'],
            'principal_company_id' => $agreement->principal_company_id,
            'base_amount' => $base,
            'commission_type_snapshot' => $type,
            'commission_value_snapshot' => $value,
            'commission_amount' => $amount,
            'currency_id' => $data['currency_id'] ?? null,
            'status' => 1,
            'calculated_at' => now(),
            'row_version' => 1,
        ]);
    }
}
