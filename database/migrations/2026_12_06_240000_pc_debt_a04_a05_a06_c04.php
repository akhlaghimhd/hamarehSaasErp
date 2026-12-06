<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-A04 subscription metadata (catalog side only).
 * PC-DEBT-A05 license classification (catalog side only).
 * PC-DEBT-A06 digital delivery channel.
 * PC-DEBT-C04 packing hierarchy (inner/outer/pallet factors vs base UOM).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                if (! Schema::hasColumn('product_templates', 'subscription_interval_unit')) {
                    $table->string('subscription_interval_unit', 20)->nullable(); // day|week|month|year
                }
                if (! Schema::hasColumn('product_templates', 'subscription_interval_count')) {
                    $table->unsignedInteger('subscription_interval_count')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'subscription_trial_days')) {
                    $table->unsignedInteger('subscription_trial_days')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'license_class')) {
                    $table->string('license_class', 40)->nullable(); // perpetual|term|seat
                }
                if (! Schema::hasColumn('product_templates', 'license_term_days')) {
                    $table->unsignedInteger('license_term_days')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'digital_delivery_channel')) {
                    $table->string('digital_delivery_channel', 40)->nullable(); // download|stream|email|api
                }
                if (! Schema::hasColumn('product_templates', 'digital_asset_ref')) {
                    $table->string('digital_asset_ref', 255)->nullable();
                }
            });
        }

        if (Schema::hasTable('product_variants')) {
            Schema::table('product_variants', function (Blueprint $table) {
                if (! Schema::hasColumn('product_variants', 'units_per_inner')) {
                    $table->decimal('units_per_inner', 14, 4)->nullable();
                }
                if (! Schema::hasColumn('product_variants', 'inners_per_outer')) {
                    $table->decimal('inners_per_outer', 14, 4)->nullable();
                }
                if (! Schema::hasColumn('product_variants', 'outers_per_pallet')) {
                    $table->decimal('outers_per_pallet', 14, 4)->nullable();
                }
                if (! Schema::hasColumn('product_variants', 'inner_uom_code')) {
                    $table->string('inner_uom_code', 20)->nullable();
                }
                if (! Schema::hasColumn('product_variants', 'outer_uom_code')) {
                    $table->string('outer_uom_code', 20)->nullable();
                }
                if (! Schema::hasColumn('product_variants', 'pallet_uom_code')) {
                    $table->string('pallet_uom_code', 20)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                foreach ([
                    'subscription_interval_unit',
                    'subscription_interval_count',
                    'subscription_trial_days',
                    'license_class',
                    'license_term_days',
                    'digital_delivery_channel',
                    'digital_asset_ref',
                ] as $col) {
                    if (Schema::hasColumn('product_templates', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
        if (Schema::hasTable('product_variants')) {
            Schema::table('product_variants', function (Blueprint $table) {
                foreach ([
                    'units_per_inner',
                    'inners_per_outer',
                    'outers_per_pallet',
                    'inner_uom_code',
                    'outer_uom_code',
                    'pallet_uom_code',
                ] as $col) {
                    if (Schema::hasColumn('product_variants', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
