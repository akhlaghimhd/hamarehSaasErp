<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-F03 — shared template + company-local extension.
 *
 * A local extension points at a shared (tenant-wide) template and may override
 * limited commercial fields for one company without cloning the full product graph.
 * company_id is a logical UUID (Org SoR); no physical FK across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                // 1=standalone, 2=shared_master, 3=company_extension
                if (! Schema::hasColumn('product_templates', 'catalog_share_mode')) {
                    $table->unsignedTinyInteger('catalog_share_mode')->default(1);
                }
                if (! Schema::hasColumn('product_templates', 'shared_from_template_id')) {
                    $table->uuid('shared_from_template_id')->nullable();
                    $table->index(['tenant_id', 'shared_from_template_id'], 'idx_pt_tenant_shared_from');
                }
                if (! Schema::hasColumn('product_templates', 'owner_company_id')) {
                    $table->uuid('owner_company_id')->nullable();
                    $table->index(['tenant_id', 'owner_company_id'], 'idx_pt_tenant_owner_company');
                }
            });
        }

        if (! Schema::hasTable('product_template_extensions')) {
            Schema::create('product_template_extensions', function (Blueprint $table) {
                $table->uuid('product_template_extension_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('shared_template_id');
                $table->uuid('extension_template_id');
                $table->uuid('company_id');
                $table->boolean('inherit_variants')->default(true);
                $table->boolean('inherit_attributes')->default(true);
                $table->boolean('is_active')->default(true);
                $table->string('note', 500)->nullable();
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->unsignedBigInteger('row_version')->default(1);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['tenant_id', 'shared_template_id', 'company_id'], 'uq_pte_tenant_shared_company');
                $table->unique(['tenant_id', 'extension_template_id'], 'uq_pte_tenant_extension');
                $table->index(['tenant_id', 'company_id'], 'idx_pte_tenant_company');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_template_extensions');
        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                foreach (['catalog_share_mode', 'shared_from_template_id', 'owner_company_id'] as $col) {
                    if (Schema::hasColumn('product_templates', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
