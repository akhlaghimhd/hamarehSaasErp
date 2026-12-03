<?php

namespace App\Modules\Marketing\Services;

use App\Base\Context\TenantContext;
use App\Modules\Marketing\Models\MktLead;
use App\Modules\Marketing\Models\MktLeadActivity;
use App\Modules\Marketing\Models\MktLeadSource;
use App\Modules\Marketing\Models\MktPipelineStage;
use Illuminate\Support\Str;

class MarketingService
{
    public function createSource(array $data): MktLeadSource
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        return MktLeadSource::create([
            'lead_source_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'code' => $data['code'],
            'name' => $data['name'],
            'is_active' => $data['is_active'] ?? true,
            'row_version' => 1,
        ]);
    }

    public function createStage(array $data): MktPipelineStage
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        return MktPipelineStage::create([
            'pipeline_stage_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'code' => $data['code'],
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_won' => $data['is_won'] ?? false,
            'is_lost' => $data['is_lost'] ?? false,
            'is_active' => $data['is_active'] ?? true,
            'row_version' => 1,
        ]);
    }

    public function createLead(array $data): MktLead
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        MktPipelineStage::where('pipeline_stage_id', $data['pipeline_stage_id'])->firstOrFail();

        return MktLead::create([
            'lead_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'company_id' => $data['company_id'],
            'lead_number' => $data['lead_number'] ?? ('L-'.now()->format('Ymd').'-'.strtoupper(Str::random(4))),
            'display_name' => $data['display_name'],
            'organization_name' => $data['organization_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'lead_source_id' => $data['lead_source_id'] ?? null,
            'pipeline_stage_id' => $data['pipeline_stage_id'],
            'status' => (int) ($data['status'] ?? MktLead::STATUS_OPEN),
            'owner_user_id' => $data['owner_user_id'] ?? null,
            'owner_channel_partner_id' => $data['owner_channel_partner_id'] ?? null,
            'product_variant_id' => $data['product_variant_id'] ?? null,
            'product_category_id' => $data['product_category_id'] ?? null,
            'estimated_value' => $data['estimated_value'] ?? null,
            'currency_code' => $data['currency_code'] ?? null,
            'notes' => $data['notes'] ?? null,
            'row_version' => 1,
        ]);
    }

    public function moveStage(string $leadId, string $stageId): MktLead
    {
        $lead = MktLead::where('lead_id', $leadId)->firstOrFail();
        MktPipelineStage::where('pipeline_stage_id', $stageId)->firstOrFail();

        $lead->update([
            'pipeline_stage_id' => $stageId,
            'row_version' => ((int) ($lead->row_version ?? 1)) + 1,
        ]);

        return $lead->fresh();
    }

    public function addActivity(string $leadId, array $data): MktLeadActivity
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        MktLead::where('lead_id', $leadId)->firstOrFail();

        return MktLeadActivity::create([
            'lead_activity_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'lead_id' => $leadId,
            'activity_type' => $data['activity_type'],
            'subject' => $data['subject'] ?? null,
            'body' => $data['body'] ?? null,
            'performed_by' => $data['performed_by'] ?? null,
            'performed_at' => $data['performed_at'] ?? now(),
            'row_version' => 1,
        ]);
    }

    public function listLeads(?string $companyId = null, ?string $channelPartnerId = null)
    {
        $q = MktLead::query()->orderByDesc('created_at');
        if ($companyId) {
            $q->where('company_id', $companyId);
        }
        if ($channelPartnerId) {
            $q->where('owner_channel_partner_id', $channelPartnerId);
        }

        return $q->get();
    }
}
