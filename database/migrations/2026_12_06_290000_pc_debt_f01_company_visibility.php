<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-F01 — company-scoped catalog visibility (Catalog side).
 *
 * Empty set for a template = visible to all companies in tenant (default).
 * Non-empty set = only listed companies may use the template in commercial flows.
 * Org company master remains SoR; only UUID logical reference is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_template_company_scopes')) {
            Schema::create('product_template_company_scopes', function (Blueprint $table) {
                $table->uuid('product_template_company_scope_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('product_template_id');
                $table->uuid('company_id');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['tenant_id', 'product_template_id', 'company_id'], 'uq_ptcs_tenant_tpl_company');
                $table->index(['tenant_id', 'company_id'], 'idx_ptcs_tenant_company');
            });
        }

        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                // 1=tenant-wide, 2=restricted to product_template_company_scopes
                if (! Schema::hasColumn('product_templates', 'company_scope_mode')) {
                    $table->unsignedTinyInteger('company_scope_mode')->default(1);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_template_company_scopes');
        if (Schema::hasTable('product_templates') && Schema::hasColumn('product_templates', 'company_scope_mode')) {
            Schema::table('product_templates', function (Blueprint $table) {
                $table->dropColumn('company_scope_mode');
            });
        }
    }
};
