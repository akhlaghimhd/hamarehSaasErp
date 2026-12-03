<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ProductCatalog W0 — categories, templates, variants
 * SSOT: ProductCatalog_Table_Definitions_v1.0.md
 * RLS: ENABLE + FORCE per Law 1.3 / Tenant Isolation v1.2
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->uuid('product_category_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('parent_category_id')->nullable();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('parent_category_id');
        });

        DB::statement('CREATE UNIQUE INDEX uq_product_categories_tenant_code ON product_categories (tenant_id, code) WHERE deleted_at IS NULL');

        Schema::create('product_templates', function (Blueprint $table) {
            $table->uuid('product_template_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('product_category_id')->nullable();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->boolean('is_stockable')->default(true);
            $table->boolean('is_sellable')->default(true);
            $table->boolean('is_purchasable')->default(true);
            $table->boolean('is_manufacturable')->default(false);
            $table->boolean('is_service')->default(false);
            $table->boolean('is_digital')->default(false);
            $table->boolean('is_license')->default(false);
            $table->boolean('is_subscription')->default(false);
            $table->boolean('is_bundle')->default(false);
            $table->smallInteger('lifecycle_status')->default(1);
            $table->string('base_uom_code', 20)->nullable();
            $table->string('tax_category_code', 50)->nullable();
            $table->smallInteger('default_fulfillment_profile')->default(1);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('product_category_id');
            $table->index(['tenant_id', 'lifecycle_status']);
        });

        DB::statement('CREATE UNIQUE INDEX uq_product_templates_tenant_code ON product_templates (tenant_id, code) WHERE deleted_at IS NULL');

        Schema::create('product_variants', function (Blueprint $table) {
            $table->uuid('product_variant_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('product_template_id');
            $table->string('sku', 80);
            $table->string('barcode', 64)->nullable();
            $table->string('name_override', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_stockable')->nullable();
            $table->smallInteger('valuation_method')->nullable();
            $table->boolean('requires_batch')->default(false);
            $table->boolean('requires_serial')->default(false);
            $table->decimal('weight_net', 18, 6)->nullable();
            $table->decimal('weight_gross', 18, 6)->nullable();
            $table->string('weight_uom_code', 20)->nullable();
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('product_template_id');
        });

        DB::statement('CREATE UNIQUE INDEX uq_product_variants_tenant_sku ON product_variants (tenant_id, sku) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX uq_product_variants_tenant_barcode ON product_variants (tenant_id, barcode) WHERE barcode IS NOT NULL AND deleted_at IS NULL');

        foreach (['product_categories', 'product_templates', 'product_variants'] as $table) {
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
        foreach (['product_variants', 'product_templates', 'product_categories'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$table} ON {$table}");
            Schema::dropIfExists($table);
        }
    }
};
