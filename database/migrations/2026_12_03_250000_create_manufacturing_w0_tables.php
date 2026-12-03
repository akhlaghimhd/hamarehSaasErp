<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Manufacturing W0 — BOM + work centers + production orders (variant-based) */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mfg_boms')) {
            Schema::create('mfg_boms', function (Blueprint $table) {
                $table->uuid('bom_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('company_id');
                $table->uuid('finished_variant_id');
                $table->string('version_code', 50);
                $table->boolean('is_active')->default(true);
                $table->smallInteger('status')->default(1);
                $table->timestampsTz();
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->softDeletesTz();
                $table->uuid('deleted_by')->nullable();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX uq_mfg_boms_version ON mfg_boms (tenant_id, finished_variant_id, version_code) WHERE deleted_at IS NULL');
        }

        if (! Schema::hasTable('mfg_bom_components')) {
            Schema::create('mfg_bom_components', function (Blueprint $table) {
                $table->uuid('bom_component_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('bom_id');
                $table->uuid('component_variant_id');
                $table->decimal('quantity', 20, 4);
                $table->string('uom_code', 20);
                $table->decimal('scrap_percent', 20, 4)->default(0);
                $table->integer('sort_order')->default(0);
                $table->timestampTz('created_at')->useCurrent();
                $table->softDeletesTz();
                $table->index('tenant_id');
                $table->index('bom_id');
            });
        }

        if (! Schema::hasTable('mfg_work_centers')) {
            Schema::create('mfg_work_centers', function (Blueprint $table) {
                $table->uuid('work_center_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('company_id');
                $table->string('code', 50);
                $table->string('name', 200);
                $table->boolean('is_active')->default(true);
                $table->timestampsTz();
                $table->uuid('created_by')->nullable();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX uq_mfg_work_centers_code ON mfg_work_centers (tenant_id, company_id, code) WHERE deleted_at IS NULL');
        }

        if (! Schema::hasTable('mfg_production_orders')) {
            Schema::create('mfg_production_orders', function (Blueprint $table) {
                $table->uuid('production_order_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('company_id');
                $table->string('order_number', 100);
                $table->uuid('finished_variant_id');
                $table->uuid('bom_id')->nullable();
                $table->decimal('qty_planned', 20, 4);
                $table->decimal('qty_completed', 20, 4)->default(0);
                $table->smallInteger('status')->default(1);
                $table->string('source_document_type', 50)->nullable();
                $table->uuid('source_document_id')->nullable();
                $table->timestampsTz();
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->softDeletesTz();
                $table->uuid('deleted_by')->nullable();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX uq_mfg_po_num ON mfg_production_orders (tenant_id, company_id, order_number) WHERE deleted_at IS NULL');
        }

        foreach (['mfg_boms', 'mfg_bom_components', 'mfg_work_centers', 'mfg_production_orders'] as $table) {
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
        foreach (['mfg_production_orders', 'mfg_work_centers', 'mfg_bom_components', 'mfg_boms'] as $t) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$t} ON {$t}");
            Schema::dropIfExists($t);
        }
    }
};
