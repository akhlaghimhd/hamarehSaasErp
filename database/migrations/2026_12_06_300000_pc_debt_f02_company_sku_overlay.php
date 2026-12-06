<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-F02 — company-local SKU / barcode overlay on variant.
 * Tenant-level SKU remains on product_variants; this table holds optional per-company codes.
 * Logical company_id only (no cross-module physical FK).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_variant_company_overlays')) {
            Schema::create('product_variant_company_overlays', function (Blueprint $table) {
                $table->uuid('product_variant_company_overlay_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('product_variant_id');
                $table->uuid('company_id');
                $table->string('local_sku', 80)->nullable();
                $table->string('local_barcode', 80)->nullable();
                $table->string('local_name', 200)->nullable();
                $table->boolean('is_active')->default(true);
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->unsignedBigInteger('row_version')->default(1);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['tenant_id', 'product_variant_id', 'company_id'], 'uq_pvco_tenant_variant_company');
                $table->unique(['tenant_id', 'company_id', 'local_sku'], 'uq_pvco_tenant_company_local_sku');
                $table->index(['tenant_id', 'company_id', 'local_barcode'], 'idx_pvco_tenant_company_barcode');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variant_company_overlays');
    }
};
