<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PC-DEBT-B02 — template-level spec values (non-axis attributes). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_template_specs')) {
            Schema::create('product_template_specs', function (Blueprint $table) {
                $table->uuid('product_template_spec_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('product_template_id');
                $table->uuid('product_attribute_id');
                $table->uuid('product_attribute_value_id')->nullable();
                $table->string('free_text_value', 500)->nullable();
                $table->unsignedInteger('sequence')->default(0);
                $table->timestamps();

                $table->unique(['tenant_id', 'product_template_id', 'product_attribute_id'], 'uq_pts_tenant_tpl_attr');
                $table->index(['tenant_id', 'product_template_id'], 'idx_pts_tenant_tpl');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_template_specs');
    }
};
