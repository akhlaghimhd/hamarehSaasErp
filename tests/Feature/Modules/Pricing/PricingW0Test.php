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

class PricingW0Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $variantId;

    protected string $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PRC_W0', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'prc-full',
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

        $this->token = $this->user->createToken('prc-w0', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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
    public function can_create_list_add_item_and_resolve_price(): void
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

        $item = $this->withHeaders($h)->postJson('/api/v1/pricing/price-lists/'.$listId.'/items', [
            'product_variant_id' => $this->variantId,
            'uom_code' => 'EA',
            'min_qty' => 1,
            'unit_price' => 15000,
        ]);
        $item->assertStatus(201);

        $resolved = $this->withHeaders($h)->postJson('/api/v1/pricing/resolve', [
            'company_id' => $this->companyId,
            'product_variant_id' => $this->variantId,
            'qty' => 2,
            'uom_code' => 'EA',
        ]);
        $resolved->assertStatus(200);
        $this->assertEquals(15000, (float) $resolved->json('data.unit_price'));
    }
}
