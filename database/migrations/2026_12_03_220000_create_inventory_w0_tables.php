<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory W0 — warehouses, locations, stock balances, movements
 * SSOT: Inventory_Table_Definitions_v1.1.md + Capability Catalog W0
 * Stock keyed by product_variant_id (ProductCatalog). No inv_items.
 * RLS: ENABLE + FORCE per Law 1.3
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_warehouses', function (Blueprint $table) {
            $table->uuid('warehouse_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('company_id');
            $table->string('code', 50);
            $table->string('name', 200);
            $table->uuid('channel_partner_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index(['tenant_id', 'company_id']);
        });

        DB::statement('CREATE UNIQUE INDEX uq_inv_warehouses_code ON inv_warehouses (tenant_id, company_id, code) WHERE deleted_at IS NULL');

        Schema::create('inv_locations', function (Blueprint $table) {
            $table->uuid('location_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('warehouse_id');
            $table->string('code', 50);
            $table->string('name', 200);
            $table->smallInteger('location_type')->default(1); // 1 Storage 2 Receiving 3 Shipping 4 QC
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->softDeletesTz();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('warehouse_id');
        });

        DB::statement('CREATE UNIQUE INDEX uq_inv_locations_code ON inv_locations (warehouse_id, code) WHERE deleted_at IS NULL');

        Schema::create('inv_stock_balances', function (Blueprint $table) {
            $table->uuid('stock_balance_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('company_id');
            $table->uuid('warehouse_id');
            $table->uuid('location_id')->nullable();
            $table->uuid('product_variant_id');
            $table->uuid('batch_id')->nullable();
            $table->decimal('qty_on_hand', 20, 4)->default(0);
            $table->decimal('qty_reserved', 20, 4)->default(0);
            // qty_available maintained in app for portability (GENERATED optional on PG later)
            $table->decimal('qty_available', 20, 4)->default(0);
            $table->timestampTz('updated_at')->useCurrent();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index(['tenant_id', 'product_variant_id']);
            $table->index(['tenant_id', 'warehouse_id']);
        });

        DB::statement("CREATE UNIQUE INDEX uq_inv_stock_balance ON inv_stock_balances (
            tenant_id,
            warehouse_id,
            COALESCE(location_id, '00000000-0000-0000-0000-000000000000'::uuid),
            product_variant_id,
            COALESCE(batch_id, '00000000-0000-0000-0000-000000000000'::uuid)
        )");

        Schema::create('inv_movements', function (Blueprint $table) {
            $table->uuid('movement_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('company_id');
            $table->string('movement_number', 50)->nullable();
            $table->smallInteger('movement_type'); // 1 receipt 2 issue 3 transfer 4 adjust
            $table->smallInteger('status')->default(1); // 1 draft 2 posted
            $table->string('source_document_type', 50)->nullable();
            $table->uuid('source_document_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index(['tenant_id', 'company_id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('inv_movement_lines', function (Blueprint $table) {
            $table->uuid('movement_line_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('movement_id');
            $table->uuid('product_variant_id');
            $table->decimal('qty', 20, 4);
            $table->uuid('from_warehouse_id')->nullable();
            $table->uuid('from_location_id')->nullable();
            $table->uuid('to_warehouse_id')->nullable();
            $table->uuid('to_location_id')->nullable();
            $table->uuid('batch_id')->nullable();
            $table->integer('line_no')->default(1);
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('movement_id');
            $table->index('product_variant_id');
        });

        foreach (['inv_warehouses', 'inv_locations', 'inv_stock_balances', 'inv_movements', 'inv_movement_lines'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("
                CREATE POLICY tenant_isolation_{$table} ON {$table}
                USING (
                    tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid
                )
                WITH CHECK (
                    tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid
                )
            ");
        }
    }

    public function down(): void
    {
        foreach (['inv_movement_lines', 'inv_movements', 'inv_stock_balances', 'inv_locations', 'inv_warehouses'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$table} ON {$table}");
            Schema::dropIfExists($table);
        }
    }
};
