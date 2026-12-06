<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-G01 media policy fields on variant images (when table exists).
 * PC-DEBT-G02 template translations.
 * PC-DEBT-H03 approval fields on product_templates.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_variant_images')) {
            Schema::table('product_variant_images', function (Blueprint $table) {
                if (! Schema::hasColumn('product_variant_images', 'media_kind')) {
                    // image|document|video_url
                    $table->string('media_kind', 20)->default('image');
                }
                if (! Schema::hasColumn('product_variant_images', 'storage_driver')) {
                    // local|s3|cdn_url
                    $table->string('storage_driver', 20)->default('local');
                }
                if (! Schema::hasColumn('product_variant_images', 'alt_text')) {
                    $table->string('alt_text', 255)->nullable();
                }
                if (! Schema::hasColumn('product_variant_images', 'mime_type')) {
                    $table->string('mime_type', 80)->nullable();
                }
                if (! Schema::hasColumn('product_variant_images', 'byte_size')) {
                    $table->unsignedBigInteger('byte_size')->nullable();
                }
            });
        }

        if (! Schema::hasTable('product_template_translations')) {
            Schema::create('product_template_translations', function (Blueprint $table) {
                $table->uuid('product_template_translation_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('product_template_id');
                $table->string('locale', 16);
                $table->string('name', 200);
                $table->text('description')->nullable();
                $table->string('short_description', 500)->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'product_template_id', 'locale'], 'uq_ptt_tenant_tpl_locale');
                $table->index(['tenant_id', 'locale'], 'idx_ptt_tenant_locale');
            });
        }

        if (Schema::hasTable('product_templates')) {
            Schema::table('product_templates', function (Blueprint $table) {
                if (! Schema::hasColumn('product_templates', 'approval_status')) {
                    // 1=draft, 2=pending, 3=approved, 4=rejected
                    $table->unsignedTinyInteger('approval_status')->default(1);
                }
                if (! Schema::hasColumn('product_templates', 'approval_requested_at')) {
                    $table->timestamp('approval_requested_at')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'approval_requested_by')) {
                    $table->uuid('approval_requested_by')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'approved_by')) {
                    $table->uuid('approved_by')->nullable();
                }
                if (! Schema::hasColumn('product_templates', 'approval_note')) {
                    $table->string('approval_note', 500)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_template_translations');
    }
};
