<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-A09: sales/purchase/stock UOM on template.
 * PC-DEBT-C02: document valuation_method meaning (column already exists on variants).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                if (! Schema::hasColumn('product_templates', 'sales_uom_code')) {
                    $table->string('sales_uom_code', 20)->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'purchase_uom_code')) {
                    $table->string('purchase_uom_code', 20)->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'stock_uom_code')) {
                    $table->string('stock_uom_code', 20)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_templates')) {
            return;
        }
        Schema::table('product_templates', function (Blueprint $table) {
            foreach (['sales_uom_code', 'purchase_uom_code', 'stock_uom_code'] as $col) {
                if (Schema::hasColumn('product_templates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
