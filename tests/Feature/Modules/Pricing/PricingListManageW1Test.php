<?php

namespace Tests\Feature\Modules\Pricing;

use App\Base\Context\ScopeContext;
use App\Base\Context\TenantContext;
use App\Modules\IdentityCore\Models\TenantPermission;
use App\Modules\IdentityCore\Models\TenantRole;
use App\Modules\IdentityCore\Models\TenantRolePermission;
use App\Modules\IdentityCore\Models\TenantUser;
use App\Modules\IdentityCore\Models\TenantUserRole;
use App\Modules\IdentityCore\Models\User;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PricingListManageW1Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $variantId;

    protected string $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PRC_MG_W1', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'prc-mg-full',
            'name' => 'Pricing',
            'status' => 1,
        ]);

        foreach (['pricing.list.view', 'pricing.list.manage'] as $code) {
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'Pricing',
                'action_type' => str_contains($code, 'manage') ? 'UPDATE' : 'READ',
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

        $this->token = $this->user->createToken('prc-mg-w1', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        ScopeContext::resetInstance();

        $templateId = (string) Str::uuid();
        $this->variantId = (string) Str::uuid();
        ProductTemplate::withoutGlobalScopes()->create([
            'product_template_id' => $templateId,
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'P-T1',
            'name' => 'محصول قیمت',
            'lifecycle_status' => 2,
            'row_version' => 1,
        ]);
        ProductVariant::withoutGlobalScopes()->create([
            'product_variant_id' => $this->variantId,
            'tenant_id' => $this->tenant->tenant_id,
            'product_template_id' => $templateId,
            'sku' => 'P-SKU-1',
            'is_active' => true,
            'row_version' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function can_deactivate_soft_delete_and_restore_price_list(): void
    {
        $h = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $list = $this->withHeaders($h)->postJson('/api/v1/pricing/price-lists', [
            'company_id' => $this->companyId,
            'code' => 'STD',
            'name' => 'لیست استاندارد',
            'currency_code' => 'IRR',
            'is_default' => true,
        ]);
        $list->assertStatus(201);
        $listId = $list->json('data.price_list_id');

        $off = $this->withHeaders($h)->putJson('/api/v1/pricing/price-lists/'.$listId, [
            'status' => 0,
        ]);
        $off->assertStatus(200);
        $this->assertEquals(0, (int) $off->json('data.status'));
        $this->assertFalse((bool) $off->json('data.is_default'));

        $del = $this->withHeaders($h)->deleteJson('/api/v1/pricing/price-lists/'.$listId);
        $del->assertStatus(200);

        $active = $this->withHeaders($h)->getJson('/api/v1/pricing/price-lists?company_id='.$this->companyId);
        $active->assertStatus(200);
        $this->assertCount(0, $active->json('data'));

        $trash = $this->withHeaders($h)->getJson('/api/v1/pricing/price-lists?company_id='.$this->companyId.'&only_trashed=1');
        $trash->assertStatus(200);
        $this->assertCount(1, $trash->json('data'));

        $rest = $this->withHeaders($h)->postJson('/api/v1/pricing/price-lists/'.$listId.'/restore');
        $rest->assertStatus(200);
        $this->assertEquals(1, (int) $rest->json('data.status'));
    }
}
