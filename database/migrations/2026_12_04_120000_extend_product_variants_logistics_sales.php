<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ProductCatalog — extend product_variants for logistics & sales constraints.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_variants')) {
            return;
        }

        Schema::table('product_variants', function (Blueprint $table) {
            if (! Schema::hasColumn('product_variants', 'length_val')) {
                $table->decimal('length_val', 18, 6)->nullable();
            }
            if (! Schema::hasColumn('product_variants', 'width_val')) {
                $table->decimal('width_val', 18, 6)->nullable();
            }
            if (! Schema::hasColumn('product_variants', 'height_val')) {
                $table->decimal('height_val', 18, 6)->nullable();
            }
            if (! Schema::hasColumn('product_variants', 'dimension_uom_code')) {
                $table->string('dimension_uom_code', 20)->nullable();
            }
            if (! Schema::hasColumn('product_variants', 'min_order_qty')) {
                $table->decimal('min_order_qty', 18, 4)->nullable();
            }
            if (! Schema::hasColumn('product_variants', 'order_multiple')) {
                $table->decimal('order_multiple', 18, 4)->nullable();
            }
            if (! Schema::hasColumn('product_variants', 'notes')) {
                $table->text('notes')->nullable();
            }
            if (! Schema::hasColumn('product_variants', 'image_url')) {
                $table->string('image_url', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_variants')) {
            return;
        }

        Schema::table('product_variants', function (Blueprint $table) {
            foreach (['length_val', 'width_val', 'height_val', 'dimension_uom_code', 'min_order_qty', 'order_multiple', 'notes', 'image_url'] as $col) {
                if (Schema::hasColumn('product_variants', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
