<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_orders') && ! Schema::hasColumn('purchase_orders', 'company_id')) {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->uuid('company_id')->nullable()->after('tenant_id');
            });
        }

        if (Schema::hasTable('purchase_order_items')) {
            if (! Schema::hasColumn('purchase_order_items', 'product_variant_id')) {
                Schema::table('purchase_order_items', function (Blueprint $table) {
                    $table->uuid('product_variant_id')->nullable()->after('item_id');
                });
            }
            DB::statement('ALTER TABLE purchase_order_items ALTER COLUMN item_id DROP NOT NULL');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_po_items_variant ON purchase_order_items (tenant_id, product_variant_id) WHERE deleted_at IS NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_order_items') && Schema::hasColumn('purchase_order_items', 'product_variant_id')) {
            Schema::table('purchase_order_items', function (Blueprint $table) {
                $table->dropColumn('product_variant_id');
            });
        }
        if (Schema::hasTable('purchase_orders') && Schema::hasColumn('purchase_orders', 'company_id')) {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->dropColumn('company_id');
            });
        }
    }
};
