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

/** S1 — bundle expand contract for OrderManagement consumers. */
class ProductCatalogBundleExpandS1Test extends TestCase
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

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PC_BND_E', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pc-bundle-e',
            'name' => 'PC Bundle Expand',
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

        $this->token = $this->user->createToken('pc-bundle-e', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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
    public function expand_multiplies_qty_and_can_skip_optional(): void
    {
        $h = $this->h();

        $comp = $this->withHeaders($h)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'EXP-COMP',
            'name' => 'جزء الزامی',
            'create_default_variant' => true,
        ]);
        $comp->assertStatus(201);
        $compTid = $comp->json('data.product_template_id');
        $compVid = $comp->json('data.default_variant.product_variant_id')
            ?? ProductVariant::query()->where('product_template_id', $compTid)->value('product_variant_id');

        $opt = $this->withHeaders($h)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'EXP-OPT',
            'name' => 'جزء اختیاری',
            'create_default_variant' => true,
        ]);
        $opt->assertStatus(201);
        $optTid = $opt->json('data.product_template_id');
        $optVid = $opt->json('data.default_variant.product_variant_id')
            ?? ProductVariant::query()->where('product_template_id', $optTid)->value('product_variant_id');

        $this->assertNotEmpty($compVid);
        $this->assertNotEmpty($optVid);

        $bundle = $this->withHeaders($h)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'EXP-BND',
            'name' => 'بسته تست',
            'is_bundle' => true,
            'is_stockable' => false,
            'create_default_variant' => true,
        ]);
        $bundle->assertStatus(201);
        $bid = $bundle->json('data.product_template_id');

        $this->withHeaders($h)->putJson("/api/v1/product-catalog/templates/{$bid}/bundle-components", [
            'components' => [
                ['component_variant_id' => $compVid, 'qty' => 2, 'is_optional' => false],
                ['component_variant_id' => $optVid, 'qty' => 1, 'is_optional' => true],
            ],
        ])->assertStatus(200);

        $full = $this->withHeaders($h)->getJson(
            "/api/v1/product-catalog/templates/{$bid}/bundle-expand?qty=3"
        );
        $full->assertStatus(200);
        $this->assertCount(2, $full->json('data'));
        $required = collect($full->json('data'))->firstWhere('component_variant_id', $compVid);
        $this->assertSame(6.0, (float) $required['qty']);

        $strict = $this->withHeaders($h)->getJson(
            "/api/v1/product-catalog/templates/{$bid}/bundle-expand?qty=3&include_optional=0"
        );
        $strict->assertStatus(200);
        $this->assertCount(1, $strict->json('data'));
    }
}
