<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory W0 alignment — existing inv_warehouses / locations / stock_balances already shipped.
 * Adds company_id, product_variant_id path, inv_movements tables, FORCE RLS where missing.
 * SSOT target: Inventory_Table_Definitions_v1.1 (variant-based stock).
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- inv_warehouses: additive columns ---
        if (Schema::hasTable('inv_warehouses')) {
            Schema::table('inv_warehouses', function (Blueprint $table) {
                if (! Schema::hasColumn('inv_warehouses', 'company_id')) {
                    $table->uuid('company_id')->nullable()->after('tenant_id');
                }
                if (! Schema::hasColumn('inv_warehouses', 'channel_partner_id')) {
                    $table->uuid('channel_partner_id')->nullable();
                }
                if (! Schema::hasColumn('inv_warehouses', 'is_active')) {
                    $table->boolean('is_active')->nullable();
                }
            });

            // Backfill is_active from status when present
            if (Schema::hasColumn('inv_warehouses', 'status') && Schema::hasColumn('inv_warehouses', 'is_active')) {
                DB::statement('UPDATE inv_warehouses SET is_active = (status = 1) WHERE is_active IS NULL');
            }
        } else {
            Schema::create('inv_warehouses', function (Blueprint $table) {
                $table->uuid('warehouse_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('company_id')->nullable();
                $table->uuid('branch_id')->nullable();
                $table->string('code', 50);
                $table->string('name', 200);
                $table->uuid('channel_partner_id')->nullable();
                $table->boolean('is_bonded')->default(false);
                $table->smallInteger('status')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestampsTz();
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->softDeletesTz();
                $table->uuid('deleted_by')->nullable();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_inv_warehouses_code ON inv_warehouses (tenant_id, code) WHERE deleted_at IS NULL');
        }

        // --- inv_locations ---
        if (Schema::hasTable('inv_locations')) {
            Schema::table('inv_locations', function (Blueprint $table) {
                if (! Schema::hasColumn('inv_locations', 'location_type')) {
                    $table->smallInteger('location_type')->default(1);
                }
                if (! Schema::hasColumn('inv_locations', 'is_active')) {
                    $table->boolean('is_active')->nullable();
                }
            });
            if (Schema::hasColumn('inv_locations', 'status') && Schema::hasColumn('inv_locations', 'is_active')) {
                DB::statement('UPDATE inv_locations SET is_active = (status = 1) WHERE is_active IS NULL');
            }
        }

        // --- inv_stock_balances: product_variant_id path ---
        if (Schema::hasTable('inv_stock_balances')) {
            // Drop physical FK to inv_items so variant-only balances are allowed
            DB::statement('ALTER TABLE inv_stock_balances DROP CONSTRAINT IF EXISTS fk_inv_stock_balances_item');

            Schema::table('inv_stock_balances', function (Blueprint $table) {
                if (! Schema::hasColumn('inv_stock_balances', 'product_variant_id')) {
                    $table->uuid('product_variant_id')->nullable();
                }
                if (! Schema::hasColumn('inv_stock_balances', 'company_id')) {
                    $table->uuid('company_id')->nullable();
                }
                if (! Schema::hasColumn('inv_stock_balances', 'batch_id')) {
                    $table->uuid('batch_id')->nullable();
                }
            });

            // Allow legacy item_id null for new variant rows
            DB::statement('ALTER TABLE inv_stock_balances ALTER COLUMN item_id DROP NOT NULL');
            // location_id stays required in legacy schema when present

            DB::statement('CREATE INDEX IF NOT EXISTS idx_inv_stock_balances_variant ON inv_stock_balances (tenant_id, product_variant_id)');
        }

        // --- New movement tables (do not replace inv_documents) ---
        if (! Schema::hasTable('inv_movements')) {
            Schema::create('inv_movements', function (Blueprint $table) {
                $table->uuid('movement_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('company_id');
                $table->string('movement_number', 50)->nullable();
                $table->smallInteger('movement_type');
                $table->smallInteger('status')->default(1);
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
            });
        }

        if (! Schema::hasTable('inv_movement_lines')) {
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
        }

        // RLS ENABLE + FORCE for movement tables + ensure FORCE on core inv tables
        foreach (['inv_warehouses', 'inv_locations', 'inv_stock_balances', 'inv_movements', 'inv_movement_lines'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$table} ON {$table}");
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
        foreach (['inv_movement_lines', 'inv_movements'] as $table) {
            if (Schema::hasTable($table)) {
                DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$table} ON {$table}");
                Schema::dropIfExists($table);
            }
        }
        // Do not drop legacy inv_* tables or columns in down
    }
};
