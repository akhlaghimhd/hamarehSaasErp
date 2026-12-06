<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-A01: product_kind on templates (policy profile key).
 * PC-DEBT-B01: usage_kind on attributes (axis vs spec).
 * PC-DEBT-C03: shelf_life_days + requires_expiry on variants.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_templates') && ! Schema::hasColumn('product_templates', 'product_kind')) {
            Schema::table('product_templates', function (Blueprint $table) {
                $table->string('product_kind', 40)->nullable();
            });
        }

        if (Schema::hasTable('product_attributes') && ! Schema::hasColumn('product_attributes', 'usage_kind')) {
            Schema::table('product_attributes', function (Blueprint $table) {
                // axis = drives variant matrix; spec = informational only
                $table->string('usage_kind', 20)->default('axis');
            });
        }

        if (Schema::hasTable('product_variants')) {
            Schema::table('product_variants', function (Blueprint $table) {
                if (! Schema::hasColumn('product_variants', 'shelf_life_days')) {
                    $table->unsignedInteger('shelf_life_days')->nullable();
                }
                if (! Schema::hasColumn('product_variants', 'requires_expiry')) {
                    $table->boolean('requires_expiry')->default(false);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_templates') && Schema::hasColumn('product_templates', 'product_kind')) {
            Schema::table('product_templates', function (Blueprint $table) {
                $table->dropColumn('product_kind');
            });
        }
        if (Schema::hasTable('product_attributes') && Schema::hasColumn('product_attributes', 'usage_kind')) {
            Schema::table('product_attributes', function (Blueprint $table) {
                $table->dropColumn('usage_kind');
            });
        }
        if (Schema::hasTable('product_variants')) {
            Schema::table('product_variants', function (Blueprint $table) {
                if (Schema::hasColumn('product_variants', 'shelf_life_days')) {
                    $table->dropColumn('shelf_life_days');
                }
                if (Schema::hasColumn('product_variants', 'requires_expiry')) {
                    $table->dropColumn('requires_expiry');
                }
            });
        }
    }
};
