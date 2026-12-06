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
use App\Modules\ProductCatalog\Models\ProductAttribute;
use App\Modules\ProductCatalog\Models\ProductAttributeValue;
use App\Modules\ProductCatalog\Services\AttributeCombinationPolicy;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PC-DEBT-B06 — attribute combination uniqueness among active variants.
 */
class ProductCatalogComboUniquenessB06Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'tenant_code' => 'PCAT_B06',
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
            'code' => 'pcat-b06',
            'name' => 'Product Catalog B06',
            'status' => 1,
        ]);

        foreach ([
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.variant.create',
            'product-catalog.variant.update',
            'product-catalog.attribute.view',
            'product-catalog.attribute.create',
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
            'pcat-b06',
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
    public function rejects_second_variant_with_same_attribute_combination(): void
    {
        $tpl = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'B06-TPL',
                'name' => 'قالب ترکیب',
                'is_stockable' => true,
                'create_default_variant' => false,
            ]);
        $tpl->assertStatus(201);
        $templateId = $tpl->json('data.product_template_id');

        $attr = ProductAttribute::create([
            'product_attribute_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'COLOR',
            'name' => 'رنگ',
            'input_type' => 'select',
            'is_variant' => true,
            'is_active' => true,
            'row_version' => 1,
        ]);
        $red = ProductAttributeValue::create([
            'product_attribute_value_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'product_attribute_id' => $attr->product_attribute_id,
            'code' => 'RED',
            'name' => 'قرمز',
            'is_active' => true,
            'row_version' => 1,
        ]);

        $lines = [[
            'product_attribute_id' => $attr->product_attribute_id,
            'product_attribute_value_id' => $red->product_attribute_value_id,
        ]];

        $v1 = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates/'.$templateId.'/variants', [
                'sku' => 'B06-RED-1',
                'attribute_values' => $lines,
            ]);
        $v1->assertStatus(201);

        $v2 = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates/'.$templateId.'/variants', [
                'sku' => 'B06-RED-2',
                'attribute_values' => $lines,
            ]);

        $v2->assertStatus(422);
        $this->assertStringContainsString('ترکیب', (string) $v2->json('message'));
    }

    #[Test]
    public function policy_allows_different_combinations(): void
    {
        $tpl = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'B06-TPL2',
                'name' => 'قالب ترکیب ۲',
                'is_stockable' => true,
                'create_default_variant' => false,
            ]);
        $templateId = $tpl->json('data.product_template_id');

        $attr = ProductAttribute::create([
            'product_attribute_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'SIZE',
            'name' => 'سایز',
            'input_type' => 'select',
            'is_variant' => true,
            'is_active' => true,
            'row_version' => 1,
        ]);
        $s = ProductAttributeValue::create([
            'product_attribute_value_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'product_attribute_id' => $attr->product_attribute_id,
            'code' => 'S',
            'name' => 'کوچک',
            'is_active' => true,
            'row_version' => 1,
        ]);
        $m = ProductAttributeValue::create([
            'product_attribute_value_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'product_attribute_id' => $attr->product_attribute_id,
            'code' => 'M',
            'name' => 'متوسط',
            'is_active' => true,
            'row_version' => 1,
        ]);

        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates/'.$templateId.'/variants', [
                'sku' => 'B06-S',
                'attribute_values' => [[
                    'product_attribute_id' => $attr->product_attribute_id,
                    'product_attribute_value_id' => $s->product_attribute_value_id,
                ]],
            ])->assertStatus(201);

        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates/'.$templateId.'/variants', [
                'sku' => 'B06-M',
                'attribute_values' => [[
                    'product_attribute_id' => $attr->product_attribute_id,
                    'product_attribute_value_id' => $m->product_attribute_value_id,
                ]],
            ])->assertStatus(201);

        $this->assertFalse(AttributeCombinationPolicy::existsOnTemplate($templateId, [[
            'product_attribute_id' => $attr->product_attribute_id,
            'product_attribute_value_id' => (string) Str::uuid(),
        ]]));
    }
}
