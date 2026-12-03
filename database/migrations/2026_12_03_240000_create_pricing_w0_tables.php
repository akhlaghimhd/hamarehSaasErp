<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pricing W0 — price_lists + price_list_items by product_variant_id
 * SSOT: Pricing_Capability_Catalog_and_Table_Definitions_v1.0
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('price_lists')) {
            Schema::create('price_lists', function (Blueprint $table) {
                $table->uuid('price_list_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('company_id');
                $table->string('code', 50);
                $table->string('name', 200);
                $table->string('currency_code', 10);
                $table->date('valid_from')->nullable();
                $table->date('valid_to')->nullable();
                $table->boolean('is_default')->default(false);
                $table->smallInteger('status')->default(1);
                $table->timestampsTz();
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->softDeletesTz();
                $table->uuid('deleted_by')->nullable();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
                $table->index(['tenant_id', 'company_id']);
            });
            DB::statement('CREATE UNIQUE INDEX uq_price_lists_code ON price_lists (tenant_id, company_id, code) WHERE deleted_at IS NULL');
        }

        if (! Schema::hasTable('price_list_items')) {
            Schema::create('price_list_items', function (Blueprint $table) {
                $table->uuid('price_list_item_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('price_list_id');
                $table->uuid('product_variant_id');
                $table->string('uom_code', 20);
                $table->decimal('min_qty', 20, 4)->default(1);
                $table->decimal('unit_price', 20, 4);
                $table->timestampTz('created_at')->useCurrent();
                $table->softDeletesTz();
                $table->index('tenant_id');
                $table->index('price_list_id');
                $table->index(['price_list_id', 'product_variant_id']);
            });
        }

        foreach (['price_lists', 'price_list_items'] as $table) {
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
        foreach (['price_list_items', 'price_lists'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$table} ON {$table}");
            Schema::dropIfExists($table);
        }
    }
};
