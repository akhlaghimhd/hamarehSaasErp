<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-B04 — forbidden attribute combinations per template.
 * fingerprint = sorted product_attribute_value_id UUIDs joined by '|'
 * (same convention as AttributeCombinationPolicy).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_template_combo_exclusions')) {
            return;
        }

        Schema::create('product_template_combo_exclusions', function (Blueprint $table) {
            $table->uuid('combo_exclusion_id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('product_template_id')->index();
            $table->string('fingerprint', 512);
            $table->string('note', 255)->nullable();
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->unsignedBigInteger('row_version')->default(1);

            $table->unique(
                ['tenant_id', 'product_template_id', 'fingerprint'],
                'uq_pc_tpl_combo_excl_fp'
            );
        });

        // FORCE RLS pattern used by ProductCatalog operational tables.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE product_template_combo_exclusions ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE product_template_combo_exclusions FORCE ROW LEVEL SECURITY');
            DB::statement(
                "CREATE POLICY tenant_isolation_product_template_combo_exclusions ON product_template_combo_exclusions\n                 USING (tenant_id::text = current_setting('app.tenant_id', true))\n                 WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_template_combo_exclusions');
    }
};
