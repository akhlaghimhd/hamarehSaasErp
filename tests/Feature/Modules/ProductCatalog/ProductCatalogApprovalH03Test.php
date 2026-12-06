<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductApprovalPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogApprovalH03Test extends TestCase
{
    #[Test]
    public function draft_can_go_pending(): void
    {
        ProductApprovalPolicy::assertTransition(
            ProductApprovalPolicy::DRAFT,
            ProductApprovalPolicy::PENDING
        );
        $this->assertTrue(true);
    }

    #[Test]
    public function draft_cannot_approve_directly(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductApprovalPolicy::assertTransition(
            ProductApprovalPolicy::DRAFT,
            ProductApprovalPolicy::APPROVED
        );
    }

    #[Test]
    public function pending_can_approve_or_reject(): void
    {
        ProductApprovalPolicy::assertTransition(
            ProductApprovalPolicy::PENDING,
            ProductApprovalPolicy::APPROVED
        );
        ProductApprovalPolicy::assertTransition(
            ProductApprovalPolicy::PENDING,
            ProductApprovalPolicy::REJECTED
        );
        $this->assertTrue(true);
    }
}
