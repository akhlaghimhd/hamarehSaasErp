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
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PC-DEBT-A02 / C05 — template flag & stockability policy
 */
class ProductCatalogFlagPolicyA02Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'tenant_code' => 'PCAT_A02',
            'status' => 1,
        ]);

        $this->user = User::factory()->create(['status' => 1]);

        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pcat-a02',
            'name' => 'Product Catalog A02',
            'status' => 1,
        ]);

        foreach ([
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.template.update',
            'product-catalog.variant.create',
        ] as $code) {
            $parts = explode('.', $code);
            $action = strtoupper($parts[2] ?? 'VIEW');
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'ProductCatalog',
                'action_type' => $action,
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

        $this->token = $this->user->createToken(
            'pcat-a02',
            ['tenant:'.$this->tenant->tenant_id]
        )->plainTextToken;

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

    protected function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];
    }

    #[Test]
    public function rejects_service_that_is_stockable(): void
    {
        $res = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'BAD-SVC-STOCK',
                'name' => 'خدمت اشتباه',
                'is_service' => true,
                'is_stockable' => true,
                'is_sellable' => true,
                'create_default_variant' => true,
                'default_sku' => 'BAD-SVC-STOCK-01',
            ]);

        $res->assertStatus(422);
        $this->assertStringContainsString('موجودی', (string) $res->json('message'));
    }

    #[Test]
    public function rejects_digital_that_is_stockable(): void
    {
        $res = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'BAD-DIG-STOCK',
                'name' => 'دیجیتال اشتباه',
                'is_digital' => true,
                'is_stockable' => true,
                'create_default_variant' => true,
                'default_sku' => 'BAD-DIG-STOCK-01',
            ]);

        $res->assertStatus(422);
    }

    #[Test]
    public function rejects_manufacturable_without_stockable(): void
    {
        $res = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'BAD-MFG-NS',
                'name' => 'ساخت بدون موجودی',
                'is_manufacturable' => true,
                'is_stockable' => false,
                'create_default_variant' => true,
                'default_sku' => 'BAD-MFG-NS-01',
            ]);

        $res->assertStatus(422);
    }

    #[Test]
    public function accepts_valid_service_non_stockable(): void
    {
        $res = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'OK-SVC',
                'name' => 'خدمت معتبر',
                'is_service' => true,
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'lifecycle_status' => 2,
                'create_default_variant' => true,
                'default_sku' => 'OK-SVC-01',
            ]);

        $res->assertStatus(201);
        $res->assertJsonPath('data.is_service', true);
        $res->assertJsonPath('data.is_stockable', false);
    }

    #[Test]
    public function rejects_serial_on_service_variant(): void
    {
        $tpl = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'SVC-NOSERIAL',
                'name' => 'خدمت بدون سریال',
                'is_service' => true,
                'is_stockable' => false,
                'create_default_variant' => false,
            ]);
        $tpl->assertStatus(201);
        $id = $tpl->json('data.product_template_id');

        $var = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates/'.$id.'/variants', [
                'sku' => 'SVC-NOSERIAL-01',
                'requires_serial' => true,
            ]);

        $var->assertStatus(422);
    }
}
