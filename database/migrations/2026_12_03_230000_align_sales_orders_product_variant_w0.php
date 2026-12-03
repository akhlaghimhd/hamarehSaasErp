<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sales W0 alignment — company_id on headers, product_variant_id on lines.
 * Legacy item_id remains nullable for old rows/API.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_orders') && ! Schema::hasColumn('sales_orders', 'company_id')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->uuid('company_id')->nullable()->after('tenant_id');
            });
            DB::statement('CREATE INDEX IF NOT EXISTS idx_sales_orders_company ON sales_orders (tenant_id, company_id) WHERE deleted_at IS NULL');
        }

        if (Schema::hasTable('sales_order_items')) {
            if (! Schema::hasColumn('sales_order_items', 'product_variant_id')) {
                Schema::table('sales_order_items', function (Blueprint $table) {
                    $table->uuid('product_variant_id')->nullable()->after('item_id');
                });
            }
            DB::statement('ALTER TABLE sales_order_items ALTER COLUMN item_id DROP NOT NULL');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_so_items_variant ON sales_order_items (tenant_id, product_variant_id) WHERE deleted_at IS NULL');
        }

        // Soft FORCE RLS on sales tables if present
        foreach (['sales_orders', 'sales_order_items'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_order_items') && Schema::hasColumn('sales_order_items', 'product_variant_id')) {
            Schema::table('sales_order_items', function (Blueprint $table) {
                $table->dropColumn('product_variant_id');
            });
        }
        if (Schema::hasTable('sales_orders') && Schema::hasColumn('sales_orders', 'company_id')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->dropColumn('company_id');
            });
        }
    }
};
