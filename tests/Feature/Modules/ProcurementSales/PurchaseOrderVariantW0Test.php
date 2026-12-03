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

class PurchaseOrderVariantW0Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $variantId;

    protected string $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PO_VAR_W0', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'po-create',
            'name' => 'PO Create',
            'status' => 1,
        ]);

        $perm = TenantPermission::create([
            'tenant_permission_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'procurement.purchase-order.create',
            'name' => 'Create PO',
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

        $this->token = $this->user->createToken('po-var', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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
            'code' => 'PO-T1',
            'name' => 'کالای خرید',
            'lifecycle_status' => 2,
            'row_version' => 1,
        ]);

        ProductVariant::withoutGlobalScopes()->create([
            'product_variant_id' => $this->variantId,
            'tenant_id' => $this->tenant->tenant_id,
            'product_template_id' => $templateId,
            'sku' => 'PO-SKU-1',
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
    public function can_create_purchase_order_with_product_variant(): void
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/procurement-sales/purchase-orders', [
            'company_id' => $this->companyId,
            'supplier_id' => (string) Str::uuid(),
            'currency_id' => (string) Str::uuid(),
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_variant_id' => $this->variantId,
                'quantity' => 5,
                'unit_price' => 2000,
                'uom_code' => 'EA',
            ]],
        ]);

        $response->assertStatus(201);

        $poId = $response->json('data.purchase_order_id');
        $this->assertNotEmpty($poId);

        $this->assertDatabaseHas('purchase_orders', [
            'purchase_order_id' => $poId,
            'company_id' => $this->companyId,
        ]);

        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $poId,
            'product_variant_id' => $this->variantId,
            'quantity' => 5,
        ]);
    }
}
