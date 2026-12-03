<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Re-apply MFG variant/company columns if 250000 ran as no-op create-skip */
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
            try {
                DB::statement('ALTER TABLE mfg_boms ALTER COLUMN item_id DROP NOT NULL');
            } catch (\Throwable) {
            }
            try {
                DB::statement('ALTER TABLE mfg_boms ALTER COLUMN title DROP NOT NULL');
            } catch (\Throwable) {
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
            try {
                DB::statement('ALTER TABLE mfg_bom_items ALTER COLUMN material_item_id DROP NOT NULL');
            } catch (\Throwable) {
            }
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
            try {
                DB::statement('ALTER TABLE mfg_production_orders ALTER COLUMN item_id DROP NOT NULL');
            } catch (\Throwable) {
            }
            try {
                DB::statement('ALTER TABLE mfg_production_orders ALTER COLUMN start_date DROP NOT NULL');
                DB::statement('ALTER TABLE mfg_production_orders ALTER COLUMN due_date DROP NOT NULL');
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
    }
};
