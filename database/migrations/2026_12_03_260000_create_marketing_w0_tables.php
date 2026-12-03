<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Marketing W0 — lead sources, stages, leads, activities */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mkt_lead_sources')) {
            Schema::create('mkt_lead_sources', function (Blueprint $table) {
                $table->uuid('lead_source_id')->primary();
                $table->uuid('tenant_id');
                $table->string('code', 50);
                $table->string('name', 200);
                $table->boolean('is_active')->default(true);
                $table->timestampsTz();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX uq_mkt_lead_sources_code ON mkt_lead_sources (tenant_id, code) WHERE deleted_at IS NULL');
        }

        if (! Schema::hasTable('mkt_pipeline_stages')) {
            Schema::create('mkt_pipeline_stages', function (Blueprint $table) {
                $table->uuid('pipeline_stage_id')->primary();
                $table->uuid('tenant_id');
                $table->string('code', 50);
                $table->string('name', 200);
                $table->integer('sort_order')->default(0);
                $table->boolean('is_won')->default(false);
                $table->boolean('is_lost')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestampsTz();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX uq_mkt_pipeline_stages_code ON mkt_pipeline_stages (tenant_id, code) WHERE deleted_at IS NULL');
        }

        if (! Schema::hasTable('mkt_leads')) {
            Schema::create('mkt_leads', function (Blueprint $table) {
                $table->uuid('lead_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('company_id');
                $table->string('lead_number', 50)->nullable();
                $table->string('display_name', 200);
                $table->string('organization_name', 200)->nullable();
                $table->string('email', 255)->nullable();
                $table->string('phone', 50)->nullable();
                $table->uuid('lead_source_id')->nullable();
                $table->uuid('pipeline_stage_id');
                $table->smallInteger('status')->default(1);
                $table->uuid('owner_user_id')->nullable();
                $table->uuid('owner_channel_partner_id')->nullable();
                $table->uuid('campaign_id')->nullable();
                $table->uuid('product_category_id')->nullable();
                $table->uuid('product_variant_id')->nullable();
                $table->decimal('estimated_value', 20, 4)->nullable();
                $table->string('currency_code', 10)->nullable();
                $table->text('notes')->nullable();
                $table->uuid('converted_sales_order_id')->nullable();
                $table->timestampsTz();
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->softDeletesTz();
                $table->uuid('deleted_by')->nullable();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
                $table->index(['tenant_id', 'company_id']);
                $table->index(['tenant_id', 'pipeline_stage_id']);
                $table->index(['tenant_id', 'owner_channel_partner_id']);
            });
        }

        if (! Schema::hasTable('mkt_lead_activities')) {
            Schema::create('mkt_lead_activities', function (Blueprint $table) {
                $table->uuid('lead_activity_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('lead_id');
                $table->string('activity_type', 50);
                $table->string('subject', 200)->nullable();
                $table->text('body')->nullable();
                $table->uuid('performed_by')->nullable();
                $table->timestampTz('performed_at')->useCurrent();
                $table->timestampsTz();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
                $table->index('lead_id');
            });
        }

        foreach (['mkt_lead_sources', 'mkt_pipeline_stages', 'mkt_leads', 'mkt_lead_activities'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$table} ON {$table}");
            DB::statement("
                CREATE POLICY tenant_isolation_{$table} ON {$table}
                USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid)
                WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid)
            ");
        }
    }

    public function down(): void
    {
        foreach (['mkt_lead_activities', 'mkt_leads', 'mkt_pipeline_stages', 'mkt_lead_sources'] as $t) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$t} ON {$t}");
            Schema::dropIfExists($t);
        }
    }
};
