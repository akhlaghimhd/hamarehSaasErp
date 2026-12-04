<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ProductCatalog W1 — dynamic attributes for variant matrix (color, size, material, …).
 * Pattern: Attribute → Values; Template selects attributes+values; Variant stores combination.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_attributes', function (Blueprint $table) {
            $table->uuid('product_attribute_id')->primary();
            $table->uuid('tenant_id');
            $table->string('code', 50);
            $table->string('name', 120);
            $table->string('display_type', 20)->default('select'); // select|color|radio
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
        });

        DB::statement('CREATE UNIQUE INDEX uq_product_attributes_tenant_code ON product_attributes (tenant_id, code) WHERE deleted_at IS NULL');

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->uuid('product_attribute_value_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('product_attribute_id');
            $table->string('code', 50);
            $table->string('name', 120);
            $table->string('color_hex', 7)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('product_attribute_id');
        });

        DB::statement('CREATE UNIQUE INDEX uq_product_attribute_values_attr_code ON product_attribute_values (tenant_id, product_attribute_id, code) WHERE deleted_at IS NULL');

        Schema::create('product_template_attributes', function (Blueprint $table) {
            $table->uuid('product_template_attribute_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('product_template_id');
            $table->uuid('product_attribute_id');
            $table->integer('sequence')->default(0);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('product_template_id');
        });

        DB::statement('CREATE UNIQUE INDEX uq_product_template_attributes_tpl_attr ON product_template_attributes (tenant_id, product_template_id, product_attribute_id) WHERE deleted_at IS NULL');

        Schema::create('product_template_attribute_values', function (Blueprint $table) {
            $table->uuid('product_template_attribute_value_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('product_template_id');
            $table->uuid('product_attribute_id');
            $table->uuid('product_attribute_value_id');
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('product_template_id');
        });

        DB::statement('CREATE UNIQUE INDEX uq_product_tpl_attr_values ON product_template_attribute_values (tenant_id, product_template_id, product_attribute_value_id) WHERE deleted_at IS NULL');

        Schema::create('product_variant_attribute_values', function (Blueprint $table) {
            $table->uuid('product_variant_attribute_value_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('product_variant_id');
            $table->uuid('product_attribute_id');
            $table->uuid('product_attribute_value_id');
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('product_variant_id');
            $table->unique(['product_variant_id', 'product_attribute_id'], 'uq_variant_attr_once');
        });

        foreach ([
            'product_attributes',
            'product_attribute_values',
            'product_template_attributes',
            'product_template_attribute_values',
            'product_variant_attribute_values',
        ] as $table) {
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
        foreach ([
            'product_variant_attribute_values',
            'product_template_attribute_values',
            'product_template_attributes',
            'product_attribute_values',
            'product_attributes',
        ] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$table} ON {$table}");
            Schema::dropIfExists($table);
        }
    }
};
