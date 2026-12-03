<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_delivery_order_items')) {
            if (! Schema::hasColumn('sales_delivery_order_items', 'product_variant_id')) {
                Schema::table('sales_delivery_order_items', function (Blueprint $table) {
                    $table->uuid('product_variant_id')->nullable();
                });
            }
            try {
                DB::statement('ALTER TABLE sales_delivery_order_items ALTER COLUMN item_id DROP NOT NULL');
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
    }
};
