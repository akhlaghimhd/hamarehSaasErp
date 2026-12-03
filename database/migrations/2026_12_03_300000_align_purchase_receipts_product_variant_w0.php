<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_receipts')) {
            Schema::table('purchase_receipts', function (Blueprint $table) {
                if (! Schema::hasColumn('purchase_receipts', 'company_id')) {
                    $table->uuid('company_id')->nullable();
                }
                if (! Schema::hasColumn('purchase_receipts', 'location_id')) {
                    $table->uuid('location_id')->nullable();
                }
            });
        }

        if (Schema::hasTable('purchase_receipt_items')) {
            if (! Schema::hasColumn('purchase_receipt_items', 'product_variant_id')) {
                Schema::table('purchase_receipt_items', function (Blueprint $table) {
                    $table->uuid('product_variant_id')->nullable()->after('item_id');
                });
            }
            DB::statement('ALTER TABLE purchase_receipt_items ALTER COLUMN item_id DROP NOT NULL');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_pr_items_variant ON purchase_receipt_items (tenant_id, product_variant_id) WHERE deleted_at IS NULL');
        }
    }

    public function down(): void
    {
    }
};
