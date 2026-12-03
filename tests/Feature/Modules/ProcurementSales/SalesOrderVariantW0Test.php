<?php

namespace Tests\Feature\Modules\ProcurementSales;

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
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Sales W0 — create SO line with product_variant_id + company_id
 */
class SalesOrderVariantW0Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $variantId;

    protected string $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'tenant_code' => 'SO_VAR_W0',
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
            'code' => 'so-create',
            'name' => 'SO Create',
            'status' => 1,
        ]);

        $perm = TenantPermission::create([
            'tenant_permission_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'procurement.sales-order.create',
            'name' => 'Create sales order',
            'module_name' => 'ProcurementSales',
            'action_type' => 'CREATE',
            'status' => 1,
        ]);

        TenantRolePermission::create([
            'tenant_role_permission_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'tenant_role_id' => $role->tenant_role_id,
            'tenant_permission_id' => $perm->tenant_permission_id,
        ]);

        TenantUserRole::create([
            'tenant_user_role_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'tenant_role_id' => $role->tenant_role_id,
        ]);

        $this->token = $this->user->createToken(
            'so-var-w0',
            ['tenant:'.$this->tenant->tenant_id]
        )->plainTextToken;

        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        Context::add('tenant_id', $this->tenant->tenant_id);
        Context::add('user_id', $this->user->user_id);
        ScopeContext::resetInstance();

        $templateId = (string) Str::uuid();
        $this->variantId = (string) Str::uuid();

        ProductTemplate::withoutGlobalScopes()->create([
            'product_template_id' => $templateId,
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'SO-T1',
            'name' => 'کالای سفارش',
            'lifecycle_status' => 2,
            'is_sellable' => true,
            'row_version' => 1,
        ]);

        ProductVariant::withoutGlobalScopes()->create([
            'product_variant_id' => $this->variantId,
            'tenant_id' => $this->tenant->tenant_id,
            'product_template_id' => $templateId,
            'sku' => 'SO-SKU-1',
            'is_active' => true,
            'row_version' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function can_create_sales_order_with_product_variant_and_company(): void
    {
        $currencyId = (string) Str::uuid();
        $customerId = (string) Str::uuid();

        $payload = [
            'company_id' => $this->companyId,
            'customer_id' => $customerId,
            'currency_id' => $currencyId,
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_variant_id' => $this->variantId,
                'quantity' => 3,
                'unit_price' => 1000,
                'uom_code' => 'EA',
            ]],
        ];

        $headers = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $response = $this->withHeaders($headers)
            ->postJson('/api/v1/procurement-sales/sales-orders', $payload);

        if ($response->status() === 404) {
            $response = $this->withHeaders($headers)
                ->postJson('/api/v1/sales-orders', $payload);
        }

        $response->assertStatus(201);

        $orderId = $response->json('data.sales_order_id');
        $this->assertNotEmpty($orderId);

        $this->assertDatabaseHas('sales_orders', [
            'sales_order_id' => $orderId,
            'tenant_id' => $this->tenant->tenant_id,
            'company_id' => $this->companyId,
        ]);

        $this->assertDatabaseHas('sales_order_items', [
            'sales_order_id' => $orderId,
            'product_variant_id' => $this->variantId,
            'quantity' => 3,
        ]);
    }
}
