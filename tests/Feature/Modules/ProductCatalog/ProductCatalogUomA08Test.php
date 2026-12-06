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
use App\Modules\ProductCatalog\Services\ProductUomCatalog;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** PC-DEBT-A08 lite — UOM catalog */
class ProductCatalogUomA08Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PCAT_A08', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);
        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pcat-a08',
            'name' => 'PC A08',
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
        $this->token = $this->user->createToken('a08', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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
    public function lists_uom_codes(): void
    {
        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->getJson('/api/v1/product-catalog/uom-codes');

        $res->assertStatus(200);
        $data = $res->json('data');
        $this->assertIsArray($data);
        $this->assertNotEmpty($data);
        $codes = array_column($data, 'code');
        $this->assertContains('EA', $codes);
        $this->assertContains('KG', $codes);
        $this->assertTrue(ProductUomCatalog::isValid('kg'));
        $this->assertFalse(ProductUomCatalog::isValid('XYZ'));
    }

    #[Test]
    public function rejects_invalid_base_uom_code(): void
    {
        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/product-catalog/templates', [
            'code' => 'A08-BAD-UOM',
            'name' => 'UOM نامعتبر',
            'base_uom_code' => 'XYZ',
            'create_default_variant' => true,
            'default_sku' => 'A08-BAD-UOM-01',
        ]);

        $res->assertStatus(422);
    }

    #[Test]
    public function accepts_known_uom_code(): void
    {
        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/product-catalog/templates', [
            'code' => 'A08-KG',
            'name' => 'کالای وزنی',
            'base_uom_code' => 'kg',
            'is_stockable' => true,
            'create_default_variant' => true,
            'default_sku' => 'A08-KG-01',
        ]);

        $res->assertStatus(201);
        $res->assertJsonPath('data.base_uom_code', 'KG');
    }
}
