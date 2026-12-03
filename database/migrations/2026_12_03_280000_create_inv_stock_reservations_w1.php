<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** INV-W1 — reservations linked to source document (SO lines) */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inv_stock_reservations')) {
            Schema::create('inv_stock_reservations', function (Blueprint $table) {
                $table->uuid('reservation_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('company_id')->nullable();
                $table->uuid('warehouse_id');
                $table->uuid('location_id')->nullable();
                $table->uuid('product_variant_id');
                $table->decimal('qty_reserved', 20, 4);
                $table->string('source_document_type', 50);
                $table->uuid('source_document_id');
                $table->uuid('source_line_id')->nullable();
                $table->smallInteger('status')->default(1); // 1 active 2 released 3 consumed
                $table->timestampsTz();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
                $table->index(['tenant_id', 'source_document_id']);
                $table->index(['warehouse_id', 'product_variant_id']);
            });
        }

        if (Schema::hasTable('inv_stock_reservations')) {
            DB::statement('ALTER TABLE inv_stock_reservations ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE inv_stock_reservations FORCE ROW LEVEL SECURITY');
            DB::statement('DROP POLICY IF EXISTS tenant_isolation_inv_stock_reservations ON inv_stock_reservations');
            DB::statement("
                CREATE POLICY tenant_isolation_inv_stock_reservations ON inv_stock_reservations
                USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid)
                WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid)
            ");
        }
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS tenant_isolation_inv_stock_reservations ON inv_stock_reservations');
        Schema::dropIfExists('inv_stock_reservations');
    }
};
