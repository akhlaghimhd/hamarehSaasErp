<?php

namespace Tests\Feature\Modules\Marketing;

use App\Base\Context\ScopeContext;
use App\Base\Context\TenantContext;
use App\Modules\IdentityCore\Models\TenantPermission;
use App\Modules\IdentityCore\Models\TenantRole;
use App\Modules\IdentityCore\Models\TenantRolePermission;
use App\Modules\IdentityCore\Models\TenantUser;
use App\Modules\IdentityCore\Models\TenantUserRole;
use App\Modules\IdentityCore\Models\User;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MarketingW0Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'MKT_W0', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'mkt-full',
            'name' => 'MKT',
            'status' => 1,
        ]);

        foreach ([
            'marketing.lead.view',
            'marketing.lead.create',
            'marketing.lead.update',
            'marketing.activity.manage',
            'marketing.stage.manage',
        ] as $code) {
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'Marketing',
                'action_type' => 'UPDATE',
                'status' => 1,
            ]);
            TenantRolePermission::create([
                'tenant_role_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'tenant_role_id' => $role->tenant_role_id,
                'tenant_permission_id' => $perm->tenant_permission_id,
            ]);
        }

        TenantUserRole::create([
            'tenant_user_role_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'tenant_role_id' => $role->tenant_role_id,
        ]);

        $this->token = $this->user->createToken('mkt-w0', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        ScopeContext::resetInstance();
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function can_create_stage_lead_and_activity(): void
    {
        $h = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $stage = $this->withHeaders($h)->postJson('/api/v1/marketing/pipeline-stages', [
            'code' => 'NEW',
            'name' => 'جدید',
            'sort_order' => 1,
        ]);
        $stage->assertStatus(201);
        $stageId = $stage->json('data.pipeline_stage_id');

        $lead = $this->withHeaders($h)->postJson('/api/v1/marketing/leads', [
            'company_id' => $this->companyId,
            'display_name' => 'علی تست',
            'pipeline_stage_id' => $stageId,
            'email' => 'lead@example.com',
        ]);
        $lead->assertStatus(201);
        $leadId = $lead->json('data.lead_id');

        $act = $this->withHeaders($h)->postJson('/api/v1/marketing/leads/'.$leadId.'/activities', [
            'activity_type' => 'call',
            'subject' => 'تماس اول',
            'body' => 'پیگیری شد',
        ]);
        $act->assertStatus(201);

        $this->assertDatabaseHas('mkt_leads', [
            'lead_id' => $leadId,
            'tenant_id' => $this->tenant->tenant_id,
            'company_id' => $this->companyId,
        ]);
    }
}
