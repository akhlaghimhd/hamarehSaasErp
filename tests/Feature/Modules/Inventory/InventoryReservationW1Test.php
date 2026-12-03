<?php

namespace Tests\Feature\Modules\Inventory;

use App\Base\Context\ScopeContext;
use App\Base\Context\TenantContext;
use App\Modules\Inventory\Models\InvLocation;
use App\Modules\Inventory\Models\InvStockBalance;
use App\Modules\Inventory\Models\InvWarehouse;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryReservationW1Test extends TestCase
{
    protected Tenant $tenant;

    protected string $variantId;

    protected string $warehouseId;

    protected string $locationId;

    protected string $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'INV_W1', 'status' => 1]);
        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        ScopeContext::resetInstance();

        $templateId = (string) Str::uuid();
        $this->variantId = (string) Str::uuid();

        ProductTemplate::withoutGlobalScopes()->create([
            'product_template_id' => $templateId,
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'R-T1',
            'name' => 'رزرو تست',
            'lifecycle_status' => 2,
            'is_stockable' => true,
            'row_version' => 1,
        ]);

        ProductVariant::withoutGlobalScopes()->create([
            'product_variant_id' => $this->variantId,
            'tenant_id' => $this->tenant->tenant_id,
            'product_template_id' => $templateId,
            'sku' => 'R-SKU',
            'is_active' => true,
            'row_version' => 1,
        ]);

        $this->warehouseId = (string) Str::uuid();
        $this->locationId = (string) Str::uuid();

        InvWarehouse::withoutGlobalScopes()->create([
            'warehouse_id' => $this->warehouseId,
            'tenant_id' => $this->tenant->tenant_id,
            'company_id' => $this->companyId,
            'branch_id' => $this->companyId,
            'code' => 'WH-R',
            'name' => 'انبار رزرو',
            'status' => 1,
            'is_active' => true,
            'row_version' => 1,
        ]);

        InvLocation::withoutGlobalScopes()->create([
            'location_id' => $this->locationId,
            'tenant_id' => $this->tenant->tenant_id,
            'warehouse_id' => $this->warehouseId,
            'code' => 'A1',
            'name' => 'قفسه',
            'status' => 1,
            'is_active' => true,
            'row_version' => 1,
        ]);

        InvStockBalance::withoutGlobalScopes()->create([
            'stock_balance_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'company_id' => $this->companyId,
            'warehouse_id' => $this->warehouseId,
            'location_id' => $this->locationId,
            'item_id' => null,
            'product_variant_id' => $this->variantId,
            'quantity_on_hand' => 50,
            'quantity_reserved' => 0,
            'updated_at' => now(),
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
    public function reserve_for_sales_order_increases_quantity_reserved(): void
    {
        $service = app(InventoryService::class);
        $soId = (string) Str::uuid();

        $rows = $service->reserveForSalesOrder([
            'company_id' => $this->companyId,
            'warehouse_id' => $this->warehouseId,
            'sales_order_id' => $soId,
            'lines' => [[
                'product_variant_id' => $this->variantId,
                'quantity' => 12,
                'line_id' => (string) Str::uuid(),
            ]],
        ]);

        $this->assertCount(1, $rows);

        $this->assertDatabaseHas('inv_stock_balances', [
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->variantId,
            'quantity_on_hand' => 50,
            'quantity_reserved' => 12,
        ]);

        $this->assertDatabaseHas('inv_stock_reservations', [
            'source_document_id' => $soId,
            'product_variant_id' => $this->variantId,
            'qty_reserved' => 12,
            'status' => 1,
        ]);
    }
}
