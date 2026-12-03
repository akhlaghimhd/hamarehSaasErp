<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manufacturing W0 alignment — existing mfg_* tables already shipped with item_id.
 * Adds company_id + finished_variant_id / component_variant_id path.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mfg_boms')) {
            Schema::table('mfg_boms', function (Blueprint $table) {
                if (! Schema::hasColumn('mfg_boms', 'company_id')) {
                    $table->uuid('company_id')->nullable();
                }
                if (! Schema::hasColumn('mfg_boms', 'finished_variant_id')) {
                    $table->uuid('finished_variant_id')->nullable();
                }
            });
            // allow variant-only BOMs without legacy item
            DB::statement('ALTER TABLE mfg_boms ALTER COLUMN item_id DROP NOT NULL');
            if (Schema::hasColumn('mfg_boms', 'title')) {
                DB::statement('ALTER TABLE mfg_boms ALTER COLUMN title DROP NOT NULL');
            }
        }

        if (Schema::hasTable('mfg_bom_items')) {
            Schema::table('mfg_bom_items', function (Blueprint $table) {
                if (! Schema::hasColumn('mfg_bom_items', 'component_variant_id')) {
                    $table->uuid('component_variant_id')->nullable();
                }
                if (! Schema::hasColumn('mfg_bom_items', 'uom_code')) {
                    $table->string('uom_code', 20)->nullable();
                }
            });
            DB::statement('ALTER TABLE mfg_bom_items ALTER COLUMN material_item_id DROP NOT NULL');
        }

        if (Schema::hasTable('mfg_work_centers')) {
            Schema::table('mfg_work_centers', function (Blueprint $table) {
                if (! Schema::hasColumn('mfg_work_centers', 'company_id')) {
                    $table->uuid('company_id')->nullable();
                }
                if (! Schema::hasColumn('mfg_work_centers', 'is_active')) {
                    $table->boolean('is_active')->nullable();
                }
            });
            if (Schema::hasColumn('mfg_work_centers', 'status') && Schema::hasColumn('mfg_work_centers', 'is_active')) {
                DB::statement('UPDATE mfg_work_centers SET is_active = (status = 1) WHERE is_active IS NULL');
            }
        }

        if (Schema::hasTable('mfg_production_orders')) {
            Schema::table('mfg_production_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('mfg_production_orders', 'company_id')) {
                    $table->uuid('company_id')->nullable();
                }
                if (! Schema::hasColumn('mfg_production_orders', 'finished_variant_id')) {
                    $table->uuid('finished_variant_id')->nullable();
                }
                if (! Schema::hasColumn('mfg_production_orders', 'source_document_type')) {
                    $table->string('source_document_type', 50)->nullable();
                }
                if (! Schema::hasColumn('mfg_production_orders', 'source_document_id')) {
                    $table->uuid('source_document_id')->nullable();
                }
            });
            DB::statement('ALTER TABLE mfg_production_orders ALTER COLUMN item_id DROP NOT NULL');
            // start_date / due_date were NOT NULL in legacy — keep but allow default via app
            DB::statement('ALTER TABLE mfg_production_orders ALTER COLUMN start_date DROP NOT NULL');
            DB::statement('ALTER TABLE mfg_production_orders ALTER COLUMN due_date DROP NOT NULL');
        }

        foreach (['mfg_boms', 'mfg_bom_items', 'mfg_work_centers', 'mfg_production_orders'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$table} ON {$table}");
            DB::statement("
                CREATE POLICY tenant_isolation_{$table} ON {$table}
                USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid)
                WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid)
            ");
        }
    }

    public function down(): void
    {
        // additive only — no drop of legacy tables
    }
};
