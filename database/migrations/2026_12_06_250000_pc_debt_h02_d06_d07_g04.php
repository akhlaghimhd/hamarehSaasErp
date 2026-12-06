<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-H02 product change audit log.
 * PC-DEBT-D06 planning parameters on template.
 * PC-DEBT-D07 planning strategy (MTS/MTO).
 * PC-DEBT-G04 tags master + template junction.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_change_logs')) {
            Schema::create('product_change_logs', function (Blueprint $table) {
                $table->uuid('product_change_log_id')->primary();
                $table->uuid('tenant_id');
                $table->string('entity_type', 40); // template|variant|attribute
                $table->uuid('entity_id');
                $table->string('action', 40); // created|updated|deleted|restored
                $table->json('before_json')->nullable();
                $table->json('after_json')->nullable();
                $table->uuid('actor_user_id')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['tenant_id', 'entity_type', 'entity_id'], 'idx_pcl_tenant_entity');
                $table->index(['tenant_id', 'created_at'], 'idx_pcl_tenant_created');
            });
        }

        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                if (! Schema::hasColumn('product_templates', 'planning_strategy')) {
                    // 1=MTS make-to-stock, 2=MTO make-to-order
                    $table->unsignedTinyInteger('planning_strategy')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'lead_time_days')) {
                    $table->unsignedInteger('lead_time_days')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'safety_stock_qty')) {
                    $table->decimal('safety_stock_qty', 14, 4)->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'reorder_point_qty')) {
                    $table->decimal('reorder_point_qty', 14, 4)->nullable();
                }
            });
        }

        if (! Schema::hasTable('product_tags')) {
            Schema::create('product_tags', function (Blueprint $table) {
                $table->uuid('product_tag_id')->primary();
                $table->uuid('tenant_id');
                $table->string('code', 50);
                $table->string('name', 120);
                $table->string('color_hex', 16)->nullable();
                $table->boolean('is_active')->default(true);
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->uuid('deleted_by')->nullable();
                $table->unsignedBigInteger('row_version')->default(1);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['tenant_id', 'code'], 'uq_product_tags_tenant_code');
            });
        }

        if (! Schema::hasTable('product_template_tags')) {
            Schema::create('product_template_tags', function (Blueprint $table) {
                $table->uuid('product_template_tag_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('product_template_id');
                $table->uuid('product_tag_id');
                $table->timestamps();

                $table->unique(['tenant_id', 'product_template_id', 'product_tag_id'], 'uq_ptt_tenant_tpl_tag');
                $table->index(['tenant_id', 'product_tag_id'], 'idx_ptt_tenant_tag');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_template_tags');
        Schema::dropIfExists('product_tags');
        Schema::dropIfExists('product_change_logs');

        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                foreach (['planning_strategy', 'lead_time_days', 'safety_stock_qty', 'reorder_point_qty'] as $col) {
                    if (Schema::hasColumn('product_templates', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
