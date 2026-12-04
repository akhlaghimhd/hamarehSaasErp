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
 * ProductCatalog W1 — attributes, template matrix, generate variants.
 */
class ProductCatalogAttributeW1Test extends TestCase
{
    protected Tenant $tenantA;

    protected User $userA;

    protected string $tokenA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::factory()->create([
            'tenant_code' => 'PCAT_W1_A',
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
            'code' => 'pcat-attr-full',
            'name' => 'Product Catalog Attr',
            'status' => 1,
        ]);

        $permissionCodes = [
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.template.update',
            'product-catalog.variant.view',
            'product-catalog.variant.create',
            'product-catalog.attribute.view',
            'product-catalog.attribute.create',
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
            'pcat-w1-a',
            ['tenant:'.$this->tenantA->tenant_id]
        )->plainTextToken;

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

    protected function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->tokenA,
            'X-Tenant-ID' => $this->tenantA->tenant_id,
            'Accept' => 'application/json',
        ];
    }

    #[Test]
    public function can_define_attributes_set_matrix_and_generate_variants(): void
    {
        $h = $this->authHeaders();

        $tpl = $this->withHeaders($h)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'SHOE',
            'name' => 'کفش تست',
            'is_stockable' => true,
            'is_sellable' => true,
            'lifecycle_status' => 2,
            'create_default_variant' => false,
        ]);
        $tpl->assertStatus(201);
        $templateId = $tpl->json('data.product_template_id');

        $color = $this->withHeaders($h)->postJson('/api/v1/product-catalog/attributes', [
            'code' => 'COLOR',
            'name' => 'رنگ',
            'display_type' => 'color',
        ]);
        $color->assertStatus(201);
        $colorId = $color->json('data.product_attribute_id');

        $red = $this->withHeaders($h)->postJson("/api/v1/product-catalog/attributes/{$colorId}/values", [
            'code' => 'RED',
            'name' => 'قرمز',
            'color_hex' => '#FF0000',
        ]);
        $red->assertStatus(201);

        $blue = $this->withHeaders($h)->postJson("/api/v1/product-catalog/attributes/{$colorId}/values", [
            'code' => 'BLU',
            'name' => 'آبی',
        ]);
        $blue->assertStatus(201);

        $size = $this->withHeaders($h)->postJson('/api/v1/product-catalog/attributes', [
            'code' => 'SIZE',
            'name' => 'سایز',
        ]);
        $size->assertStatus(201);
        $sizeId = $size->json('data.product_attribute_id');

        $s40 = $this->withHeaders($h)->postJson("/api/v1/product-catalog/attributes/{$sizeId}/values", [
            'code' => '40',
            'name' => '۴۰',
        ]);
        $s40->assertStatus(201);
        $s42 = $this->withHeaders($h)->postJson("/api/v1/product-catalog/attributes/{$sizeId}/values", [
            'code' => '42',
            'name' => '۴۲',
        ]);
        $s42->assertStatus(201);

        $matrix = $this->withHeaders($h)->putJson("/api/v1/product-catalog/templates/{$templateId}/attribute-matrix", [
            'attributes' => [
                [
                    'product_attribute_id' => $colorId,
                    'value_ids' => [
                        $red->json('data.product_attribute_value_id'),
                        $blue->json('data.product_attribute_value_id'),
                    ],
                ],
                [
                    'product_attribute_id' => $sizeId,
                    'value_ids' => [
                        $s40->json('data.product_attribute_value_id'),
                        $s42->json('data.product_attribute_value_id'),
                    ],
                ],
            ],
        ]);
        $matrix->assertStatus(200);

        $gen = $this->withHeaders($h)->postJson("/api/v1/product-catalog/templates/{$templateId}/generate-variants");
        $gen->assertStatus(201);
        $this->assertSame(4, $gen->json('data.created'));

        $list = $this->withHeaders($h)->getJson("/api/v1/product-catalog/variants?product_template_id={$templateId}");
        $list->assertStatus(200);
        $this->assertGreaterThanOrEqual(4, count($list->json('data')));
    }
}
