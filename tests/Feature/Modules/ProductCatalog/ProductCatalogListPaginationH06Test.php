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
 * PC-DEBT-H06 — server-side template list pagination / filter / sort
 */
class ProductCatalogListPaginationH06Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'tenant_code' => 'PCAT_H06',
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
            'code' => 'pcat-h06',
            'name' => 'Product Catalog H06',
            'status' => 1,
        ]);

        foreach ([
            'product-catalog.template.view',
            'product-catalog.template.create',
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
            'pcat-h06',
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
    public function templates_index_paginates_filters_and_sorts(): void
    {
        $headers = $this->authHeaders();

        foreach (['AAA-ALPHA', 'BBB-BETA', 'CCC-GAMMA'] as $i => $code) {
            $res = $this->withHeaders($headers)->postJson('/api/v1/product-catalog/templates', [
                'code' => $code,
                'name' => 'محصول '.$code,
                'lifecycle_status' => $i === 1 ? 1 : 2,
                'create_default_variant' => true,
                'default_sku' => $code.'-01',
            ]);
            $res->assertStatus(201);
        }

        $page1 = $this->withHeaders($headers)
            ->getJson('/api/v1/product-catalog/templates?per_page=2&page=1&sort=code&direction=asc');

        $page1->assertStatus(200);
        $page1->assertJsonPath('meta.per_page', 2);
        $page1->assertJsonPath('meta.current_page', 1);
        $this->assertGreaterThanOrEqual(3, (int) $page1->json('meta.total'));
        $this->assertCount(2, $page1->json('data'));
        $this->assertSame('AAA-ALPHA', $page1->json('data.0.code'));

        $page2 = $this->withHeaders($headers)
            ->getJson('/api/v1/product-catalog/templates?per_page=2&page=2&sort=code&direction=asc');
        $page2->assertStatus(200);
        $page2->assertJsonPath('meta.current_page', 2);
        $this->assertNotEmpty($page2->json('data'));

        $search = $this->withHeaders($headers)
            ->getJson('/api/v1/product-catalog/templates?q=BETA');
        $search->assertStatus(200);
        $codes = collect($search->json('data'))->pluck('code')->all();
        $this->assertContains('BBB-BETA', $codes);
        foreach ($codes as $c) {
            $this->assertStringContainsString('BETA', $c);
        }

        $lifecycle = $this->withHeaders($headers)
            ->getJson('/api/v1/product-catalog/templates?lifecycle_status=1');
        $lifecycle->assertStatus(200);
        foreach ($lifecycle->json('data') as $row) {
            $this->assertSame(1, (int) $row['lifecycle_status']);
        }
    }
}
