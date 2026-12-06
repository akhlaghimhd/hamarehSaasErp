<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Base\Context\ScopeContext;
use App\Base\Context\TenantContext;
use App\Modules\IdentityCore\Models\TenantPermission;
use App\Modules\IdentityCore\Models\TenantRole;
use App\Modules\IdentityCore\Models\TenantRolePermission;
use App\Modules\IdentityCore\Models\TenantUser;
use App\Modules\IdentityCore\Models\TenantUserRole;
use App\Modules\IdentityCore\Models\User;
use App\Modules\ProductCatalog\Services\ProductTaxCategoryCatalog;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** PC-DEBT-E04 lite — tax category catalog */
class ProductCatalogTaxCategoryE04Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PCAT_E04', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);
        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pcat-e04',
            'name' => 'PC E04',
            'status' => 1,
        ]);
        foreach (['product-catalog.template.view', 'product-catalog.template.create'] as $code) {
            $parts = explode('.', $code);
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'ProductCatalog',
                'action_type' => strtoupper($parts[2] ?? 'VIEW'),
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
        $this->token = $this->user->createToken('e04', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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
    public function lists_tax_categories(): void
    {
        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->getJson('/api/v1/product-catalog/tax-categories');

        $res->assertStatus(200);
        $codes = array_column($res->json('data'), 'code');
        $this->assertContains('STD', $codes);
        $this->assertContains('EXEMPT', $codes);
        $this->assertTrue(ProductTaxCategoryCatalog::isValid('std'));
        $this->assertFalse(ProductTaxCategoryCatalog::isValid('NOPE'));
    }

    #[Test]
    public function rejects_invalid_tax_category_code(): void
    {
        $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/product-catalog/templates', [
            'code' => 'E04-BAD-TAX',
            'name' => 'مالیات نامعتبر',
            'tax_category_code' => 'NOPE',
            'create_default_variant' => true,
            'default_sku' => 'E04-BAD-TAX-01',
        ])->assertStatus(422);
    }

    #[Test]
    public function accepts_known_tax_category(): void
    {
        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/product-catalog/templates', [
            'code' => 'E04-STD',
            'name' => 'مالیات استاندارد',
            'tax_category_code' => 'std',
            'is_stockable' => true,
            'create_default_variant' => true,
            'default_sku' => 'E04-STD-01',
        ]);

        $res->assertStatus(201);
        $res->assertJsonPath('data.tax_category_code', 'STD');
    }
}
