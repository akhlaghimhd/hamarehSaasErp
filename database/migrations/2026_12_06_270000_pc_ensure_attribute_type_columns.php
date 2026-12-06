<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ensure attribute type columns exist regardless of historical W1 schema drift. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_attributes')) {
            return;
        }

        Schema::table('product_attributes', function (Blueprint $table) {
            if (! Schema::hasColumn('product_attributes', 'display_type')) {
                $table->string('display_type', 20)->default('select');
            }
            if (! Schema::hasColumn('product_attributes', 'input_type')) {
                $table->string('input_type', 20)->default('select');
            }
            if (! Schema::hasColumn('product_attributes', 'is_variant')) {
                $table->boolean('is_variant')->default(true);
            }
            if (! Schema::hasColumn('product_attributes', 'usage_kind')) {
                $table->string('usage_kind', 20)->default('axis');
            }
            if (! Schema::hasColumn('product_attributes', 'is_required')) {
                $table->boolean('is_required')->default(false);
            }
            if (! Schema::hasColumn('product_attributes', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0);
            }
        });
    }

    public function down(): void
    {
        // non-destructive
    }
};
