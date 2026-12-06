<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-H05 lite — external system reference on product template.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_templates')) {
            return;
        }

        Schema::table('product_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('product_templates', 'external_ref_system')) {
                $table->string('external_ref_system', 40)->nullable();
            }
            if (! Schema::hasColumn('product_templates', 'external_ref_key')) {
                $table->string('external_ref_key', 120)->nullable();
            }
        });

        // Soft uniqueness: one external key per system per tenant (active rows only via app)
        try {
            Schema::table('product_templates', function (Blueprint $table) {
                $table->index(
                    ['tenant_id', 'external_ref_system', 'external_ref_key'],
                    'idx_product_templates_ext_ref'
                );
            });
        } catch (\Throwable) {
            // index may already exist
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_templates')) {
            return;
        }
        Schema::table('product_templates', function (Blueprint $table) {
            try {
                $table->dropIndex('idx_product_templates_ext_ref');
            } catch (\Throwable) {
            }
            if (Schema::hasColumn('product_templates', 'external_ref_key')) {
                $table->dropColumn('external_ref_key');
            }
            if (Schema::hasColumn('product_templates', 'external_ref_system')) {
                $table->dropColumn('external_ref_system');
            }
        });
    }
};
