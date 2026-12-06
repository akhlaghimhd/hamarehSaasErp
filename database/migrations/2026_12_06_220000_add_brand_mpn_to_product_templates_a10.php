<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PC-DEBT-A10 lite — free-text brand / manufacturer / MPN on template. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_templates')) {
            return;
        }

        Schema::table('product_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('product_templates', 'brand_name')) {
                $table->string('brand_name', 120)->nullable();
            }
            if (! Schema::hasColumn('product_templates', 'manufacturer_name')) {
                $table->string('manufacturer_name', 120)->nullable();
            }
            if (! Schema::hasColumn('product_templates', 'mpn')) {
                $table->string('mpn', 80)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_templates')) {
            return;
        }

        Schema::table('product_templates', function (Blueprint $table) {
            foreach (['brand_name', 'manufacturer_name', 'mpn'] as $col) {
                if (Schema::hasColumn('product_templates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
