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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MarketingQualifyW1Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'MKT_Q', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'mkt-q',
            'name' => 'MKT-Q',
            'status' => 1,
        ]);

        foreach ([
            'marketing.lead.create',
            'marketing.lead.convert',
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

        $this->token = $this->user->createToken('mkt-q', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        ScopeContext::resetInstance();
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function qualify_sets_status_and_writes_outbox(): void
    {
        $h = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $stage = $this->withHeaders($h)->postJson('/api/v1/marketing/pipeline-stages', [
            'code' => 'Q',
            'name' => 'تأیید',
        ]);
        $stage->assertStatus(201);
        $stageId = $stage->json('data.pipeline_stage_id');

        $lead = $this->withHeaders($h)->postJson('/api/v1/marketing/leads', [
            'company_id' => $this->companyId,
            'display_name' => 'مشتری تست',
            'pipeline_stage_id' => $stageId,
            'product_variant_id' => (string) Str::uuid(),
        ]);
        $lead->assertStatus(201);
        $leadId = $lead->json('data.lead_id');

        $q = $this->withHeaders($h)->postJson('/api/v1/marketing/leads/'.$leadId.'/qualify');
        $q->assertStatus(200);
        $this->assertEquals(2, $q->json('data.status'));

        $this->assertDatabaseHas('event_outbox', [
            'aggregate_id' => $leadId,
            'event_type' => 'LeadQualifiedForSales.v1',
            'tenant_id' => $this->tenant->tenant_id,
        ]);
    }
}
