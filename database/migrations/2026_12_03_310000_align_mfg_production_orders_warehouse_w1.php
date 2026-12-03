<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mfg_production_orders') && ! Schema::hasColumn('mfg_production_orders', 'warehouse_id')) {
            Schema::table('mfg_production_orders', function (Blueprint $table) {
                $table->uuid('warehouse_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mfg_production_orders') && Schema::hasColumn('mfg_production_orders', 'warehouse_id')) {
            Schema::table('mfg_production_orders', function (Blueprint $table) {
                $table->dropColumn('warehouse_id');
            });
        }
    }
};
