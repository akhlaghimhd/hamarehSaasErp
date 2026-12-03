<?php

namespace Tests\Feature\Modules\Manufacturing;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ManufacturingCompleteW1Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $fgVariantId;

    protected string $compVariantId;

    protected string $companyId;

    protected string $warehouseId;

    protected string $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'MFG_C', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'mfg-c',
            'name' => 'MFG-C',
            'status' => 1,
        ]);

        foreach (['mfg.bom.create', 'mfg.production.create', 'mfg.production.release'] as $code) {
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'Manufacturing',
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

        $this->token = $this->user->createToken('mfg-c', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        ScopeContext::resetInstance();
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);

        $this->fgVariantId = (string) Str::uuid();
        $this->compVariantId = (string) Str::uuid();
        foreach ([[$this->fgVariantId, 'FG2'], [$this->compVariantId, 'CP2']] as [$vid, $code]) {
            $tid = (string) Str::uuid();
            ProductTemplate::withoutGlobalScopes()->create([
                'product_template_id' => $tid,
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code.'-T',
                'name' => $code,
                'lifecycle_status' => 2,
                'row_version' => 1,
            ]);
            ProductVariant::withoutGlobalScopes()->create([
                'product_variant_id' => $vid,
                'tenant_id' => $this->tenant->tenant_id,
                'product_template_id' => $tid,
                'sku' => $code.'-SKU',
                'is_active' => true,
                'row_version' => 1,
            ]);
        }

        $inv = app(InventoryService::class);
        $wh = $inv->createWarehouse(['company_id' => $this->companyId, 'code' => 'WH-C', 'name' => 'تولید']);
        $this->warehouseId = $wh->warehouse_id;
        $loc = $inv->createLocation($this->warehouseId, ['code' => 'S1', 'name' => 'مواد']);
        $this->locationId = $loc->location_id;
        $inv->postMovement([
            'company_id' => $this->companyId,
            'movement_type' => 4,
            'lines' => [[
                'product_variant_id' => $this->compVariantId,
                'qty' => 100,
                'to_warehouse_id' => $this->warehouseId,
                'to_location_id' => $this->locationId,
            ]],
        ]);
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function complete_consumes_components_and_receipts_fg(): void
    {
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);

        $h = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $bom = $this->withHeaders($h)->postJson('/api/v1/manufacturing/boms', [
            'company_id' => $this->companyId,
            'finished_variant_id' => $this->fgVariantId,
            'version_code' => 'V1',
            'components' => [[
                'component_variant_id' => $this->compVariantId,
                'quantity' => 2,
                'uom_code' => 'EA',
            ]],
        ]);
        $bom->assertStatus(201);

        $po = $this->withHeaders($h)->postJson('/api/v1/manufacturing/production-orders', [
            'company_id' => $this->companyId,
            'finished_variant_id' => $this->fgVariantId,
            'bom_id' => $bom->json('data.bom_id'),
            'qty_planned' => 3,
            'warehouse_id' => $this->warehouseId,
        ]);
        $po->assertStatus(201);
        $poId = $po->json('data.production_order_id');

        $this->withHeaders($h)->postJson('/api/v1/manufacturing/production-orders/'.$poId.'/release', [
            'warehouse_id' => $this->warehouseId,
        ])->assertStatus(200);

        $done = $this->withHeaders($h)->postJson('/api/v1/manufacturing/production-orders/'.$poId.'/complete', [
            'location_id' => $this->locationId,
        ]);
        $done->assertStatus(200);
        $this->assertEquals(4, $done->json('data.status'));

        // components: 100 - 6 = 94 on hand, reserved 0
        $this->assertDatabaseHas('inv_stock_balances', [
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->compVariantId,
            'quantity_on_hand' => 94,
            'quantity_reserved' => 0,
        ]);

        // FG received 3
        $this->assertDatabaseHas('inv_stock_balances', [
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->fgVariantId,
            'quantity_on_hand' => 3,
        ]);
    }
}
