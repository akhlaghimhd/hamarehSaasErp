<?php

namespace Tests\Feature\Modules\ChannelPartner;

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

class ChannelPartnerP1Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'CHN_P1', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'chn-full',
            'name' => 'CHN',
            'status' => 1,
        ]);

        foreach ([
            'channel.partner.create',
            'channel.agreement.manage',
            'channel.commission.calculate',
        ] as $code) {
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'ChannelPartner',
                'action_type' => 'CREATE',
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

        $this->token = $this->user->createToken('chn-p1', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;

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
    public function can_create_partner_agreement_rule_and_commission(): void
    {
        $h = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $partner = $this->withHeaders($h)->postJson('/api/v1/channel-partner/partners', [
            'code' => 'AG-01',
            'name' => 'نمایندگی تهران',
        ]);
        $partner->assertStatus(201);
        $partnerId = $partner->json('data.channel_partner_id');

        $agr = $this->withHeaders($h)->postJson('/api/v1/channel-partner/agreements', [
            'channel_partner_id' => $partnerId,
            'principal_company_id' => (string) Str::uuid(),
            'can_own_leads' => true,
            'can_sell' => true,
        ]);
        $agr->assertStatus(201);
        $agrId = $agr->json('data.agreement_id');

        $rule = $this->withHeaders($h)->postJson('/api/v1/channel-partner/agreements/'.$agrId.'/commission-rules', [
            'commission_type' => 1,
            'commission_value' => 10,
        ]);
        $rule->assertStatus(201);

        $comm = $this->withHeaders($h)->postJson('/api/v1/channel-partner/commissions/calculate', [
            'agreement_id' => $agrId,
            'source_type' => 'invoice',
            'source_id' => (string) Str::uuid(),
            'base_amount' => 1000000,
        ]);
        $comm->assertStatus(201);
        $this->assertEquals(100000.0, (float) $comm->json('data.commission_amount'));
    }
}
