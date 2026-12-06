<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductCompanyScopeService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogCompanyScopeF01Test extends TestCase
{
    #[Test]
    public function mode_constants_are_stable(): void
    {
        $this->assertSame(1, ProductCompanyScopeService::MODE_TENANT_WIDE);
        $this->assertSame(2, ProductCompanyScopeService::MODE_RESTRICTED);
    }
}
