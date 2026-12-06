<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class ProductApprovalService
{
    public function requestApproval(string $templateId, ?string $note = null): ProductTemplate
    {
        $tpl = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $this->requireColumns();
        $from = (int) ($tpl->approval_status ?? ProductApprovalPolicy::DRAFT);
        ProductApprovalPolicy::assertTransition($from, ProductApprovalPolicy::PENDING);

        $tpl->update([
            'approval_status' => ProductApprovalPolicy::PENDING,
            'approval_requested_at' => now(),
            'approval_requested_by' => Auth::id() ? (string) Auth::id() : null,
            'approval_note' => $note,
            'approved_at' => null,
            'approved_by' => null,
            'row_version' => ((int) ($tpl->row_version ?? 1)) + 1,
        ]);

        ProductChangeLogWriter::write(
            'template',
            $templateId,
            'approval_requested',
            ['approval_status' => $from],
            ['approval_status' => ProductApprovalPolicy::PENDING],
            Auth::id() ? (string) Auth::id() : null
        );

        return $tpl->fresh();
    }

    public function approve(string $templateId, ?string $note = null): ProductTemplate
    {
        $tpl = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $this->requireColumns();
        $from = (int) ($tpl->approval_status ?? ProductApprovalPolicy::DRAFT);
        ProductApprovalPolicy::assertTransition($from, ProductApprovalPolicy::APPROVED);

        $tpl->update([
            'approval_status' => ProductApprovalPolicy::APPROVED,
            'approved_at' => now(),
            'approved_by' => Auth::id() ? (string) Auth::id() : null,
            'approval_note' => $note ?? $tpl->approval_note,
            'row_version' => ((int) ($tpl->row_version ?? 1)) + 1,
        ]);

        ProductChangeLogWriter::write(
            'template',
            $templateId,
            'approved',
            ['approval_status' => $from],
            ['approval_status' => ProductApprovalPolicy::APPROVED],
            Auth::id() ? (string) Auth::id() : null
        );

        return $tpl->fresh();
    }

    public function reject(string $templateId, ?string $note = null): ProductTemplate
    {
        $tpl = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $this->requireColumns();
        $from = (int) ($tpl->approval_status ?? ProductApprovalPolicy::DRAFT);
        ProductApprovalPolicy::assertTransition($from, ProductApprovalPolicy::REJECTED);

        $tpl->update([
            'approval_status' => ProductApprovalPolicy::REJECTED,
            'approved_at' => null,
            'approved_by' => null,
            'approval_note' => $note,
            'row_version' => ((int) ($tpl->row_version ?? 1)) + 1,
        ]);

        ProductChangeLogWriter::write(
            'template',
            $templateId,
            'rejected',
            ['approval_status' => $from],
            ['approval_status' => ProductApprovalPolicy::REJECTED],
            Auth::id() ? (string) Auth::id() : null
        );

        return $tpl->fresh();
    }

    private function requireColumns(): void
    {
        if (! Schema::hasColumn('product_templates', 'approval_status')) {
            throw new \RuntimeException('ستون‌های تأیید قالب هنوز migrate نشده‌اند.');
        }
    }
}
