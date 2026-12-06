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
use App\Modules\ProductCatalog\Services\FulfillmentProfileCatalog;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** PC-DEBT-A07 — named fulfillment profiles */
class ProductCatalogFulfillmentProfileA07Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'tenant_code' => 'PCAT_A07',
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
            'code' => 'pcat-a07',
            'name' => 'PC A07',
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
        $this->token = $this->user->createToken('a07', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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
    public function lists_named_fulfillment_profiles(): void
    {
        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->getJson('/api/v1/product-catalog/fulfillment-profiles');

        $res->assertStatus(200);
        $data = $res->json('data');
        $this->assertCount(5, $data);
        $this->assertSame('SHIP', $data[0]['code']);
        $this->assertNotEmpty($data[0]['label_fa']);
        $this->assertTrue(FulfillmentProfileCatalog::isValid(3));
        $this->assertFalse(FulfillmentProfileCatalog::isValid(9));
    }

    #[Test]
    public function template_show_includes_fulfillment_labels(): void
    {
        $headers = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];
        $tpl = $this->withHeaders($headers)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'A07-TPL',
            'name' => 'محصول پروفایل',
            'is_stockable' => true,
            'default_fulfillment_profile' => 3,
            'create_default_variant' => true,
            'default_sku' => 'A07-TPL-01',
        ]);
        $tpl->assertStatus(201);
        $id = $tpl->json('data.product_template_id');

        $show = $this->withHeaders($headers)->getJson('/api/v1/product-catalog/templates/'.$id);
        $show->assertStatus(200);
        $show->assertJsonPath('data.default_fulfillment_profile', 3);
        $show->assertJsonPath('data.default_fulfillment_profile_code', 'DIGITAL');
        $this->assertSame('تحویل دیجیتال', $show->json('data.default_fulfillment_profile_label'));
    }
}
