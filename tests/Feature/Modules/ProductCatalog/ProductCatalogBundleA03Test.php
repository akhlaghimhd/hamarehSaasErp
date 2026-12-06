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
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** PC-DEBT-A03 lite — bundle components API. */
class ProductCatalogBundleA03Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('product_bundle_components')) {
            $this->markTestSkipped('product_bundle_components missing — run migrate');
        }

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PC_BND_A', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pc-bundle',
            'name' => 'PC Bundle',
            'status' => 1,
        ]);

        foreach ([
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.template.update',
            'product-catalog.variant.view',
            'product-catalog.variant.create',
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

        $this->token = $this->user->createToken('pc-bundle', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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

    protected function h(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];
    }

    #[Test]
    public function bundle_sync_rejects_non_bundle_and_accepts_foreign_variant(): void
    {
        $h = $this->h();

        $plain = $this->withHeaders($h)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'PLAIN1',
            'name' => 'ساده',
            'is_bundle' => false,
            'create_default_variant' => true,
        ]);
        $plain->assertStatus(201);

        $bad = $this->withHeaders($h)->putJson(
            '/api/v1/product-catalog/templates/'.$plain->json('data.product_template_id').'/bundle-components',
            ['components' => []]
        );
        $bad->assertStatus(422);

        $compTpl = $this->withHeaders($h)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'COMP1',
            'name' => 'جزء',
            'create_default_variant' => true,
        ]);
        $compTpl->assertStatus(201);
        $compTemplateId = $compTpl->json('data.product_template_id');

        $compVid = $compTpl->json('data.default_variant.product_variant_id')
            ?? $compTpl->json('data.variants.0.product_variant_id');

        if (! $compVid) {
            $list = $this->withHeaders($h)->getJson(
                '/api/v1/product-catalog/variants?product_template_id='.$compTemplateId
            );
            $list->assertStatus(200);
            $compVid = $list->json('data.0.product_variant_id');
        }

        if (! $compVid) {
            $compVid = ProductVariant::query()
                ->where('product_template_id', $compTemplateId)
                ->value('product_variant_id');
        }

        $this->assertNotEmpty($compVid);

        $bundle = $this->withHeaders($h)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'BND1',
            'name' => 'بسته',
            'is_bundle' => true,
            'is_stockable' => false,
            'create_default_variant' => true,
        ]);
        $bundle->assertStatus(201);
        $bid = $bundle->json('data.product_template_id');

        $sync = $this->withHeaders($h)->putJson("/api/v1/product-catalog/templates/{$bid}/bundle-components", [
            'components' => [
                ['component_variant_id' => $compVid, 'qty' => 2, 'is_optional' => false],
            ],
        ]);
        $sync->assertStatus(200);
        $this->assertCount(1, $sync->json('data'));
        $this->assertSame(2.0, (float) $sync->json('data.0.qty'));
    }
}
