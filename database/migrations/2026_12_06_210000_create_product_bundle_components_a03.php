<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** PC-DEBT-A03 lite — bundle composition (parent template → component variants). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_bundle_components')) {
            return;
        }

        Schema::create('product_bundle_components', function (Blueprint $table) {
            $table->uuid('product_bundle_component_id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('parent_template_id')->index();
            $table->uuid('component_variant_id')->index();
            $table->decimal('qty', 18, 6)->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_optional')->default(false);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->unsignedBigInteger('row_version')->default(1);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'CREATE UNIQUE INDEX uq_product_bundle_components_parent_variant
                 ON product_bundle_components (tenant_id, parent_template_id, component_variant_id)
                 WHERE deleted_at IS NULL'
            );
            DB::statement('ALTER TABLE product_bundle_components ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE product_bundle_components FORCE ROW LEVEL SECURITY');
            DB::statement(
                "CREATE POLICY tenant_isolation_product_bundle_components ON product_bundle_components\n                 USING (tenant_id::text = current_setting('app.tenant_id', true))\n                 WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_bundle_components');
    }
};
