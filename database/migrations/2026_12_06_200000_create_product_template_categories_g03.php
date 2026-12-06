<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-G03 — many-to-many template ↔ category with is_primary.
 * product_templates.product_category_id remains the denormalized primary for filters.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_template_categories')) {
            return;
        }

        Schema::create('product_template_categories', function (Blueprint $table) {
            $table->uuid('product_template_category_id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('product_template_id')->index();
            $table->uuid('product_category_id')->index();
            $table->boolean('is_primary')->default(false);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->unsignedBigInteger('row_version')->default(1);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'CREATE UNIQUE INDEX uq_product_template_categories_tpl_cat
                 ON product_template_categories (tenant_id, product_template_id, product_category_id)
                 WHERE deleted_at IS NULL'
            );
            DB::statement('ALTER TABLE product_template_categories ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE product_template_categories FORCE ROW LEVEL SECURITY');
            DB::statement(
                "CREATE POLICY tenant_isolation_product_template_categories ON product_template_categories\n                 USING (tenant_id::text = current_setting('app.tenant_id', true))\n                 WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))"
            );
        }

        // Backfill primary from existing product_templates.product_category_id
        if (Schema::hasTable('product_templates')) {
            DB::statement(
                "INSERT INTO product_template_categories (
                    product_template_category_id, tenant_id, product_template_id,
                    product_category_id, is_primary, created_at, updated_at, row_version
                 )
                 SELECT gen_random_uuid(), tenant_id, product_template_id,
                        product_category_id, true, NOW(), NOW(), 1
                 FROM product_templates
                 WHERE product_category_id IS NOT NULL
                   AND deleted_at IS NULL
                 ON CONFLICT DO NOTHING"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_template_categories');
    }
};
