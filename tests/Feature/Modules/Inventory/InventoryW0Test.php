<?php

namespace Tests\Feature\Modules\Inventory;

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
 * Inventory W0 — warehouse, adjust stock by variant, tenant isolation
 */
class InventoryW0Test extends TestCase
{
    protected Tenant $tenantA;

    protected Tenant $tenantB;

    protected User $userA;

    protected string $tokenA;

    protected string $companyId;

    protected string $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::factory()->create([
            'tenant_code' => 'INV_W0_A',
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
            'code' => 'inv-full',
            'name' => 'Inventory Full',
            'status' => 1,
        ]);

        $permissionCodes = [
            'inventory.warehouse.view',
            'inventory.warehouse.create',
            'inventory.warehouse.update',
            'inventory.warehouse.delete',
            'inventory.location.view',
            'inventory.location.create',
            'inventory.stock.view',
            'inventory.movement.create',
            'inventory.movement.view',
        ];

        foreach ($permissionCodes as $code) {
            $parts = explode('.', $code);
            $action = strtoupper($parts[2] ?? 'VIEW');

            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenantA->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'Inventory',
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
            'inv-w0-a',
            ['tenant:'.$this->tenantA->tenant_id]
        )->plainTextToken;

        $this->tenantB = Tenant::factory()->create([
            'tenant_code' => 'INV_W0_B',
            'status' => 1,
        ]);

        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenantA->tenant_id);
        app()->instance('current_tenant_id', $this->tenantA->tenant_id);
        ScopeContext::resetInstance();

        $templateId = (string) Str::uuid();
        $this->variantId = (string) Str::uuid();

        ProductTemplate::withoutGlobalScopes()->create([
            'product_template_id' => $templateId,
            'tenant_id' => $this->tenantA->tenant_id,
            'code' => 'INV-T1',
            'name' => 'کالای تست انبار',
            'lifecycle_status' => 2,
            'is_stockable' => true,
            'row_version' => 1,
        ]);

        ProductVariant::withoutGlobalScopes()->create([
            'product_variant_id' => $this->variantId,
            'tenant_id' => $this->tenantA->tenant_id,
            'product_template_id' => $templateId,
            'sku' => 'INV-SKU-1',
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

    protected function authHeaders(string $token, string $tenantId): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
            'X-Tenant-ID' => $tenantId,
            'Accept' => 'application/json',
        ];
    }

    #[Test]
    public function can_create_warehouse_adjust_stock_and_list_balance(): void
    {
        $wh = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->postJson('/api/v1/inventory/warehouses', [
                'company_id' => $this->companyId,
                'code' => 'WH-01',
                'name' => 'انبار مرکزی',
            ]);

        $wh->assertStatus(201);
        $warehouseId = $wh->json('data.warehouse_id');
        $this->assertNotEmpty($warehouseId);

        $loc = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->postJson('/api/v1/inventory/warehouses/'.$warehouseId.'/locations', [
                'code' => 'A-01',
                'name' => 'قفسه ۱',
                'location_type' => 1,
            ]);

        $loc->assertStatus(201);
        $locationId = $loc->json('data.location_id');

        $mov = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->postJson('/api/v1/inventory/movements', [
                'company_id' => $this->companyId,
                'movement_type' => 4,
                'notes' => 'تعدیل اولیه',
                'lines' => [[
                    'product_variant_id' => $this->variantId,
                    'qty' => 25,
                    'to_warehouse_id' => $warehouseId,
                    'to_location_id' => $locationId,
                ]],
            ]);

        $mov->assertStatus(201);
        $this->assertEquals(2, $mov->json('data.status'));

        $this->assertDatabaseHas('inv_stock_balances', [
            'tenant_id' => $this->tenantA->tenant_id,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $this->variantId,
            'quantity_on_hand' => 25,
        ]);

        $stock = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->getJson('/api/v1/inventory/stock-balances?warehouse_id='.$warehouseId);

        $stock->assertStatus(200);
        $rows = collect($stock->json('data'));
        $this->assertTrue($rows->contains(fn ($r) => ($r['product_variant_id'] ?? null) === $this->variantId));
    }

    #[Test]
    public function tenant_a_cannot_see_warehouse_of_tenant_b(): void
    {
        $whBId = (string) Str::uuid();

        \App\Modules\Inventory\Models\InvWarehouse::withoutGlobalScopes()->create([
            'warehouse_id' => $whBId,
            'tenant_id' => $this->tenantB->tenant_id,
            'company_id' => (string) Str::uuid(),
            'branch_id' => (string) Str::uuid(),
            'code' => 'B-WH',
            'name' => 'انبار B',
            'status' => 1,
            'is_active' => true,
            'row_version' => 1,
        ]);

        $index = $this->withHeaders($this->authHeaders($this->tokenA, $this->tenantA->tenant_id))
            ->getJson('/api/v1/inventory/warehouses');

        $index->assertStatus(200);
        $ids = collect($index->json('data'))->pluck('warehouse_id')->all();
        $this->assertNotContains($whBId, $ids);
    }
}
