<?php

namespace Tests\Feature\Modules\ProcurementSales;

use App\Base\Context\ScopeContext;
use App\Base\Context\TenantContext;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\ProcurementSales\Services\SalesDeliveryOrderService;
use App\Modules\ProcurementSales\Services\SalesOrderService;
use App\Modules\ProcurementSales\DTOs\CreateSalesOrderDTO;
use App\Modules\ProcurementSales\DTOs\SalesOrderItemDTO;
use App\Modules\ProcurementSales\DTOs\CreateSalesDeliveryOrderDTO;
use App\Modules\ProcurementSales\DTOs\SalesDeliveryOrderItemDTO;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SalesDeliveryConsumeW1Test extends TestCase
{
    protected Tenant $tenant;

    protected string $variantId;

    protected string $companyId;

    protected string $warehouseId;

    protected string $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'SDO_C', 'status' => 1]);
        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        Context::add('tenant_id', $this->tenant->tenant_id);
        Context::add('user_id', (string) Str::uuid());
        ScopeContext::resetInstance();
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);

        $tid = (string) Str::uuid();
        $this->variantId = (string) Str::uuid();
        ProductTemplate::withoutGlobalScopes()->create([
            'product_template_id' => $tid,
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'SDO-T',
            'name' => 'کالا',
            'lifecycle_status' => 2,
            'row_version' => 1,
        ]);
        ProductVariant::withoutGlobalScopes()->create([
            'product_variant_id' => $this->variantId,
            'tenant_id' => $this->tenant->tenant_id,
            'product_template_id' => $tid,
            'sku' => 'SDO-SKU',
            'is_active' => true,
            'row_version' => 1,
        ]);

        $inv = app(InventoryService::class);
        $wh = $inv->createWarehouse(['company_id' => $this->companyId, 'code' => 'WH-SDO', 'name' => 'فروش']);
        $this->warehouseId = $wh->warehouse_id;
        $loc = $inv->createLocation($this->warehouseId, ['code' => 'A1', 'name' => 'A']);
        $this->locationId = $loc->location_id;
        $inv->postMovement([
            'company_id' => $this->companyId,
            'movement_type' => 4,
            'lines' => [[
                'product_variant_id' => $this->variantId,
                'qty' => 20,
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
    public function post_delivery_consumes_sales_order_reservation(): void
    {
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);

        $soService = app(SalesOrderService::class);
        $order = $soService->createSalesOrder(new CreateSalesOrderDTO(
            customerId: (string) Str::uuid(),
            currencyId: (string) Str::uuid(),
            orderDate: now()->toDateString(),
            deliveryDate: null,
            warehouseId: $this->warehouseId,
            items: [new SalesOrderItemDTO(
                itemId: null,
                quantity: 5,
                unitPrice: 100,
                productVariantId: $this->variantId,
            )],
            companyId: $this->companyId,
        ));

        $soService->confirm($order->sales_order_id);

        $this->assertDatabaseHas('inv_stock_balances', [
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->variantId,
            'quantity_on_hand' => 20,
            'quantity_reserved' => 5,
        ]);

        $doService = app(SalesDeliveryOrderService::class);
        $delivery = $doService->createDeliveryOrder(new CreateSalesDeliveryOrderDTO(
            salesOrderId: $order->sales_order_id,
            customerId: $order->customer_id,
            warehouseId: $this->warehouseId,
            shippingDate: now()->toDateString(),
            shippingAddress: null,
            items: [new SalesDeliveryOrderItemDTO(
                itemId: null,
                deliveredQuantity: 5,
                unitPrice: 100,
                productVariantId: $this->variantId,
            )],
        ));

        $doService->post($delivery->delivery_order_id);

        $this->assertDatabaseHas('inv_stock_balances', [
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->variantId,
            'quantity_on_hand' => 15,
            'quantity_reserved' => 0,
        ]);
    }
}
