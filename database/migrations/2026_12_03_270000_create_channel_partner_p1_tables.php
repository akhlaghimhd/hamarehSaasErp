<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Channel Partner P1 — identity, agreement, commission rules, commissions, payouts */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('channel_partners')) {
            Schema::create('channel_partners', function (Blueprint $table) {
                $table->uuid('channel_partner_id')->primary();
                $table->uuid('tenant_id');
                $table->string('code', 50);
                $table->string('name', 200);
                $table->smallInteger('ownership_type')->default(2);
                $table->smallInteger('status')->default(1);
                $table->string('phone', 50)->nullable();
                $table->string('email', 255)->nullable();
                $table->text('address')->nullable();
                $table->uuid('business_partner_id')->nullable();
                $table->timestampsTz();
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->softDeletesTz();
                $table->uuid('deleted_by')->nullable();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX uq_channel_partners_code ON channel_partners (tenant_id, code) WHERE deleted_at IS NULL');
        }

        if (! Schema::hasTable('channel_partner_users')) {
            Schema::create('channel_partner_users', function (Blueprint $table) {
                $table->uuid('channel_partner_user_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('channel_partner_id');
                $table->uuid('user_id');
                $table->boolean('is_primary')->default(false);
                $table->smallInteger('status')->default(1);
                $table->timestampsTz();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX uq_channel_partner_users ON channel_partner_users (channel_partner_id, user_id) WHERE deleted_at IS NULL');
        }

        if (! Schema::hasTable('channel_agreements')) {
            Schema::create('channel_agreements', function (Blueprint $table) {
                $table->uuid('agreement_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('channel_partner_id');
                $table->uuid('principal_company_id');
                $table->string('agreement_number', 100);
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->smallInteger('payment_cycle')->nullable();
                $table->string('commission_earning_event', 50)->default('invoice');
                $table->smallInteger('status')->default(1);
                $table->text('description')->nullable();
                // capability flags (P1)
                $table->boolean('can_own_leads')->default(false);
                $table->boolean('can_sell')->default(true);
                $table->boolean('can_hold_stock')->default(false);
                $table->timestampsTz();
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->softDeletesTz();
                $table->uuid('deleted_by')->nullable();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
            DB::statement('CREATE UNIQUE INDEX uq_channel_agreements_number ON channel_agreements (tenant_id, agreement_number) WHERE deleted_at IS NULL');
        }

        if (! Schema::hasTable('channel_commission_rules')) {
            Schema::create('channel_commission_rules', function (Blueprint $table) {
                $table->uuid('commission_rule_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('agreement_id');
                $table->string('revenue_type', 50)->default('all');
                $table->smallInteger('commission_type')->default(1); // 1 percent 2 fixed
                $table->decimal('commission_value', 20, 4);
                $table->string('calculation_basis', 50)->nullable();
                $table->decimal('minimum_amount', 20, 4)->nullable();
                $table->decimal('maximum_amount', 20, 4)->nullable();
                $table->date('effective_from')->nullable();
                $table->date('effective_to')->nullable();
                $table->smallInteger('status')->default(1);
                $table->timestampsTz();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
                $table->index('agreement_id');
            });
        }

        if (! Schema::hasTable('channel_commissions')) {
            Schema::create('channel_commissions', function (Blueprint $table) {
                $table->uuid('commission_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('channel_partner_id');
                $table->uuid('agreement_id');
                $table->uuid('commission_rule_id')->nullable();
                $table->string('source_type', 50);
                $table->uuid('source_id');
                $table->uuid('principal_company_id')->nullable();
                $table->decimal('base_amount', 20, 4);
                $table->smallInteger('commission_type_snapshot');
                $table->decimal('commission_value_snapshot', 20, 4);
                $table->decimal('commission_amount', 20, 4);
                $table->uuid('currency_id')->nullable();
                $table->smallInteger('status')->default(1); // calculated
                $table->timestampTz('calculated_at')->nullable();
                $table->timestampTz('paid_at')->nullable();
                $table->timestampsTz();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
                $table->index('channel_partner_id');
            });
        }

        if (! Schema::hasTable('channel_payouts')) {
            Schema::create('channel_payouts', function (Blueprint $table) {
                $table->uuid('payout_id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('channel_partner_id');
                $table->string('payout_number', 100);
                $table->decimal('total_amount', 20, 4);
                $table->uuid('currency_id')->nullable();
                $table->date('payout_date')->nullable();
                $table->string('payment_reference', 100)->nullable();
                $table->smallInteger('status')->default(1);
                $table->text('description')->nullable();
                $table->timestampsTz();
                $table->softDeletesTz();
                $table->bigInteger('row_version')->default(1);
                $table->index('tenant_id');
            });
        }

        foreach ([
            'channel_partners', 'channel_partner_users', 'channel_agreements',
            'channel_commission_rules', 'channel_commissions', 'channel_payouts',
        ] as $table) {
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
        foreach ([
            'channel_payouts', 'channel_commissions', 'channel_commission_rules',
            'channel_agreements', 'channel_partner_users', 'channel_partners',
        ] as $t) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation_{$t} ON {$t}");
            Schema::dropIfExists($t);
        }
    }
};
