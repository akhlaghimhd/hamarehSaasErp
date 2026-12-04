<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ProductCatalog — variant image gallery (local disk now; object storage later).
 * See docs: ADR note on media bucket integration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variant_images', function (Blueprint $table) {
            $table->uuid('product_variant_image_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('product_variant_id');
            $table->string('storage_path', 500);
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->uuid('deleted_by')->nullable();
            $table->bigInteger('row_version')->default(1);

            $table->index('tenant_id');
            $table->index('product_variant_id');
            $table->index(['product_variant_id', 'is_primary']);
        });

        Schema::table('product_variant_images', function (Blueprint $table) {
            $table->foreign('product_variant_id')
                ->references('product_variant_id')
                ->on('product_variants')
                ->onDelete('cascade');
        });

        DB::statement('ALTER TABLE product_variant_images ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE product_variant_images FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation_product_variant_images ON product_variant_images
            USING (
                tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid
            )
            WITH CHECK (
                tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid
            )
        ");
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS tenant_isolation_product_variant_images ON product_variant_images');
        Schema::dropIfExists('product_variant_images');
    }
};
