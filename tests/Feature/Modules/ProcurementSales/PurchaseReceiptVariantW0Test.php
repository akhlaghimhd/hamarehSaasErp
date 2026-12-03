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
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PurchaseReceiptVariantW0Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $variantId;

    protected string $companyId;

    protected string $warehouseId;

    protected string $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PR_VAR', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pr-full',
            'name' => 'PR',
            'status' => 1,
        ]);

        foreach (['procurement.purchase-receipt.create', 'procurement.purchase-receipt.post'] as $code) {
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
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
        }

        TenantUserRole::create([
            'tenant_user_role_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'tenant_role_id' => $role->tenant_role_id,
        ]);

        $this->token = $this->user->createToken('pr-var', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        Context::add('tenant_id', $this->tenant->tenant_id);
        Context::add('user_id', $this->user->user_id);
        ScopeContext::resetInstance();
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);

        $templateId = (string) Str::uuid();
        $this->variantId = (string) Str::uuid();
        ProductTemplate::withoutGlobalScopes()->create([
            'product_template_id' => $templateId,
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'PR-T',
            'name' => 'کالای رسید',
            'lifecycle_status' => 2,
            'row_version' => 1,
        ]);
        ProductVariant::withoutGlobalScopes()->create([
            'product_variant_id' => $this->variantId,
            'tenant_id' => $this->tenant->tenant_id,
            'product_template_id' => $templateId,
            'sku' => 'PR-SKU',
            'is_active' => true,
            'row_version' => 1,
        ]);

        $inv = app(InventoryService::class);
        $wh = $inv->createWarehouse(['company_id' => $this->companyId, 'code' => 'WH-PR', 'name' => 'انبار رسید']);
        $this->warehouseId = $wh->warehouse_id;
        $loc = $inv->createLocation($this->warehouseId, ['code' => 'R1', 'name' => 'دریافت']);
        $this->locationId = $loc->location_id;
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function post_receipt_increases_on_hand_for_variant(): void
    {
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);

        $h = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $create = $this->withHeaders($h)->postJson('/api/v1/procurement-sales/purchase-receipts', [
            'company_id' => $this->companyId,
            'purchase_order_id' => (string) Str::uuid(),
            'supplier_id' => (string) Str::uuid(),
            'warehouse_id' => $this->warehouseId,
            'location_id' => $this->locationId,
            'receipt_date' => now()->toDateString(),
            'items' => [[
                'product_variant_id' => $this->variantId,
                'received_quantity' => 7,
                'unit_price' => 100,
            ]],
        ]);
        $create->assertStatus(201);
        $id = $create->json('data.purchase_receipt_id');

        $post = $this->withHeaders($h)->postJson('/api/v1/procurement-sales/purchase-receipts/'.$id.'/post');
        $post->assertStatus(200);

        $this->assertDatabaseHas('inv_stock_balances', [
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->variantId,
            'quantity_on_hand' => 7,
        ]);
    }
}
