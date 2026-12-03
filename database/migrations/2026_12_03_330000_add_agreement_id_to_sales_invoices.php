<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_invoices') && ! Schema::hasColumn('sales_invoices', 'agreement_id')) {
            Schema::table('sales_invoices', function (Blueprint $table) {
                $table->uuid('agreement_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_invoices') && Schema::hasColumn('sales_invoices', 'agreement_id')) {
            Schema::table('sales_invoices', function (Blueprint $table) {
                $table->dropColumn('agreement_id');
            });
        }
    }
};
