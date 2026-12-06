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
 * PC-DEBT-I02 — broader Feature coverage for flag / stockability policy matrix.
 * Complements ProductCatalogFlagPolicyA02Test.
 */
class ProductCatalogFlagPolicyI02Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'tenant_code' => 'PCAT_I02',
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
            'code' => 'pcat-i02',
            'name' => 'PC I02',
            'status' => 1,
        ]);
        foreach ([
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.template.update',
        ] as $code) {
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
        $this->token = $this->user->createToken('i02', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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
    public function rejects_license_that_is_stockable(): void
    {
        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'I02-LIC-STK',
                'name' => 'لایسنس اشتباه',
                'is_license' => true,
                'is_stockable' => true,
                'create_default_variant' => true,
                'default_sku' => 'I02-LIC-STK-01',
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function rejects_subscription_that_is_stockable(): void
    {
        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'I02-SUB-STK',
                'name' => 'اشتراک اشتباه',
                'is_subscription' => true,
                'is_stockable' => true,
                'create_default_variant' => true,
                'default_sku' => 'I02-SUB-STK-01',
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function rejects_service_that_is_manufacturable(): void
    {
        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'I02-SVC-MFG',
                'name' => 'خدمت قابل ساخت',
                'is_service' => true,
                'is_stockable' => false,
                'is_manufacturable' => true,
                'create_default_variant' => true,
                'default_sku' => 'I02-SVC-MFG-01',
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function rejects_digital_that_is_manufacturable(): void
    {
        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'I02-DIG-MFG',
                'name' => 'دیجیتال قابل ساخت',
                'is_digital' => true,
                'is_stockable' => false,
                'is_manufacturable' => true,
                'create_default_variant' => true,
                'default_sku' => 'I02-DIG-MFG-01',
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function accepts_manufacturable_stockable_goods(): void
    {
        $res = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'I02-MFG-OK',
                'name' => 'کالای قابل ساخت',
                'is_manufacturable' => true,
                'is_stockable' => true,
                'is_sellable' => true,
                'is_purchasable' => true,
                'create_default_variant' => true,
                'default_sku' => 'I02-MFG-OK-01',
            ]);
        $res->assertStatus(201);
        $res->assertJsonPath('data.is_manufacturable', true);
        $res->assertJsonPath('data.is_stockable', true);
    }

    #[Test]
    public function accepts_digital_non_stockable(): void
    {
        $res = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'I02-DIG-OK',
                'name' => 'دیجیتال معتبر',
                'is_digital' => true,
                'is_stockable' => false,
                'is_sellable' => true,
                'default_fulfillment_profile' => 3,
                'create_default_variant' => true,
                'default_sku' => 'I02-DIG-OK-01',
            ]);
        $res->assertStatus(201);
        $res->assertJsonPath('data.is_digital', true);
        $res->assertJsonPath('data.is_stockable', false);
    }

    #[Test]
    public function update_rejects_turning_service_into_stockable(): void
    {
        $create = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'I02-UPD-SVC',
                'name' => 'خدمت برای ویرایش',
                'is_service' => true,
                'is_stockable' => false,
                'create_default_variant' => true,
                'default_sku' => 'I02-UPD-SVC-01',
            ]);
        $create->assertStatus(201);
        $id = $create->json('data.product_template_id');
        $rowVersion = $create->json('data.row_version') ?? 1;

        $this->withHeaders($this->authHeaders())
            ->putJson('/api/v1/product-catalog/templates/'.$id, [
                'is_stockable' => true,
                'row_version' => $rowVersion,
            ])
            ->assertStatus(422);
    }
}
