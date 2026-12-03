<?php

namespace Tests\Feature\Modules\ChannelPartner;

use App\Base\Context\ScopeContext;
use App\Base\Context\TenantContext;
use App\Modules\ChannelPartner\Services\ChannelPartnerService;
use App\Modules\ProcurementSales\Models\SalesInvoice;
use App\Modules\ProcurementSales\Services\SalesInvoiceService;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ChannelCommissionOnInvoiceW1Test extends TestCase
{
    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'CH_INV', 'status' => 1]);
        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        ScopeContext::resetInstance();
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function accrue_on_invoice_writes_commission_snapshot(): void
    {
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenant->tenant_id]);

        $channel = app(ChannelPartnerService::class);
        $partner = $channel->createPartner(['code' => 'P-INV', 'name' => 'نماینده']);
        $companyId = (string) Str::uuid();
        $agreement = $channel->createAgreement([
            'channel_partner_id' => $partner->channel_partner_id,
            'principal_company_id' => $companyId,
            'commission_earning_event' => 'invoice',
        ]);
        $channel->addCommissionRule($agreement->agreement_id, [
            'commission_type' => 1,
            'commission_value' => 10,
        ]);

        $invoiceId = (string) Str::uuid();
        $invoice = SalesInvoice::withoutGlobalScopes()->create([
            'sales_invoice_id' => $invoiceId,
            'tenant_id' => $this->tenant->tenant_id,
            'invoice_number' => 'SINV-T',
            'customer_id' => (string) Str::uuid(),
            'agreement_id' => $agreement->agreement_id,
            'currency_id' => (string) Str::uuid(),
            'invoice_date' => now()->toDateString(),
            'subtotal_amount' => 1000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 1000,
            'status' => 2,
            'row_version' => 1,
        ]);

        app(SalesInvoiceService::class)->accrueChannelCommissionIfApplicable($invoice);

        $this->assertDatabaseHas('channel_commissions', [
            'source_type' => 'sales_invoice',
            'source_id' => $invoiceId,
            'channel_partner_id' => $partner->channel_partner_id,
            'commission_amount' => 100,
            'base_amount' => 1000,
        ]);
    }
}
