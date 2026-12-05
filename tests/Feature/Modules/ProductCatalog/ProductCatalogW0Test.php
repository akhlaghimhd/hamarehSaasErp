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
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ProductCatalog W0 — category / template(+default variant) / isolation
 */
class ProductCatalogW0Test extends TestCase
{
    protected Tenant $tenantA;

    protected Tenant $tenantB;

    protected User $userA;

    protected string $tokenA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::factory()->create([
            'tenant_code' => 'PCAT_W0_A',
            'status' => 1,
        ]);

        $this->userA = User::factory()->create(['status' => 1]);

        TenantUser::factory()->create([
            'tenant_id' => $this->tenantA->tenant_id,
            'user_id' => $this->userA->user_id,
            'status' => 1,
        ]);

        $roleA = TenantRole::factory()->create([
            'tenant_id' => $this->tenantA->tenant_id,
            'code' => 'pcat-full',
            'name' => 'Product Catalog Full',
            'status' => 1,
        ]);

        $permissionCodes = [
            'product-catalog.category.view',
            'product-catalog.category.create',
            'product-catalog.category.update',
            'product-catalog.category.delete',
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.template.update',
            'product-catalog.template.delete',
            'product-catalog.variant.view',
            'product-catalog.variant.create',
            'product-catalog.variant.update',
            'product-catalog.variant.delete',
        ];

        foreach ($permissionCodes as $code) {
            $parts = explode('.', $code);
            $action = strtoupper($parts[2] ?? 'VIEW');

            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenantA->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'ProductCatalog',
                'action_type' => $action,
                'status' => 1,
            ]);

            TenantRolePermission::create([
                'tenant_role_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenantA->tenant_id,
                'tenant_role_id' => $roleA->tenant_role_id,
                'tenant_permission_id' => $perm->tenant_permission_id,
            ]);
        }

        TenantUserRole::create([
            'tenant_user_role_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenantA->tenant_id,
            'user_id' => $this->userA->user_id,
            'tenant_role_id' => $roleA->tenant_role_id,
        ]);

        $this->tokenA = $this->userA->createToken(
            'pcat-w0-a',
            ['tenant:'.$this->tenantA->tenant_id]
        )->plainTextToken;

        $this->tenantB = Tenant::factory()->create([
            'tenant_code' => 'PCAT_W0_B',
            'status' => 1,
        ]);

        TenantContext::getInstance()->setTenantId($this->tenantA->tenant_id);
        app()->instance('current_tenant_id', $this->tenantA->tenant_id);
        ScopeContext::resetInstance();
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    protected function authHeaders(string $token, string $tenantId): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
            'X-Tenant-ID' => $tenantId,
            'Accept' => 'application/json',
        ];
    }

    #[Test]
    public function can_create_category_template_with_default_variant_and_list(): void
    {
        $cat = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->postJson('/api/v1/product-catalog/categories', [
                'code' => 'GEN',
                'name' => 'عمومی',
            ]);

        $cat->assertStatus(201);
        $categoryId = $cat->json('data.product_category_id');
        $this->assertNotEmpty($categoryId);

        $tpl = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'SKU-BASE',
                'name' => 'محصول پایه',
                'product_category_id' => $categoryId,
                'create_default_variant' => true,
                'default_sku' => 'SKU-BASE-01',
                'lifecycle_status' => 2,
            ]);

        $tpl->assertStatus(201);
        $templateId = $tpl->json('data.product_template_id');
        $this->assertNotEmpty($templateId);

        $this->assertDatabaseHas('product_templates', [
            'product_template_id' => $templateId,
            'tenant_id' => $this->tenantA->tenant_id,
            'code' => 'SKU-BASE',
        ]);

        $this->assertDatabaseHas('product_variants', [
            'product_template_id' => $templateId,
            'tenant_id' => $this->tenantA->tenant_id,
            'sku' => 'SKU-BASE-01',
        ]);

        $list = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->getJson('/api/v1/product-catalog/templates');

        $list->assertStatus(200);
        $ids = collect($list->json('data'))->pluck('product_template_id')->all();
        $this->assertContains($templateId, $ids);

        $variants = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->getJson('/api/v1/product-catalog/variants?product_template_id='.$templateId);

        $variants->assertStatus(200);
        $this->assertNotEmpty($variants->json('data'));
    }

    #[Test]
    public function create_template_persists_service_and_fulfillment_flags(): void
    {
        $tpl = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'SVC-01',
                'name' => 'خدمت مشاوره',
                'is_service' => true,
                'is_stockable' => false,
                'is_purchasable' => false,
                'is_sellable' => true,
                'is_subscription' => false,
                'is_digital' => false,
                'is_license' => false,
                'is_bundle' => false,
                'is_manufacturable' => false,
                'default_fulfillment_profile' => 2,
                'lifecycle_status' => 2,
                'create_default_variant' => true,
                'default_sku' => 'SVC-01-01',
            ]);

        $tpl->assertStatus(201);
        $templateId = $tpl->json('data.product_template_id');
        $this->assertNotEmpty($templateId);

        $this->assertDatabaseHas('product_templates', [
            'product_template_id' => $templateId,
            'tenant_id' => $this->tenantA->tenant_id,
            'code' => 'SVC-01',
            'is_service' => true,
            'is_stockable' => false,
            'is_purchasable' => false,
            'is_sellable' => true,
            'default_fulfillment_profile' => 2,
        ]);

        $show = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->getJson('/api/v1/product-catalog/templates/'.$templateId);

        $show->assertStatus(200);
        $show->assertJsonPath('data.is_service', true);
        $show->assertJsonPath('data.is_stockable', false);
        $show->assertJsonPath('data.default_fulfillment_profile', 2);
    }

    #[Test]
    public function tenant_a_cannot_see_template_of_tenant_b(): void
    {
        $templateBId = (string) Str::uuid();
        $variantBId = (string) Str::uuid();

        ProductTemplate::withoutGlobalScopes()->create([
            'product_template_id' => $templateBId,
            'tenant_id' => $this->tenantB->tenant_id,
            'code' => 'B-ONLY',
            'name' => 'Tenant B Product',
            'lifecycle_status' => 2,
            'row_version' => 1,
        ]);

        ProductVariant::withoutGlobalScopes()->create([
            'product_variant_id' => $variantBId,
            'tenant_id' => $this->tenantB->tenant_id,
            'product_template_id' => $templateBId,
            'sku' => 'B-ONLY-SKU',
            'is_active' => true,
            'row_version' => 1,
        ]);

        $index = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->getJson('/api/v1/product-catalog/templates');

        $index->assertStatus(200);
        $ids = collect($index->json('data'))->pluck('product_template_id')->all();
        $this->assertNotContains($templateBId, $ids);

        $show = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->getJson('/api/v1/product-catalog/templates/'.$templateBId);

        $show->assertStatus(404);
    }
}
