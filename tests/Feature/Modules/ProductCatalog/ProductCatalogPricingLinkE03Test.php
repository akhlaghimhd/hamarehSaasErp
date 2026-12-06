<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductPricingLinkService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogPricingLinkE03Test extends TestCase
{
    #[Test]
    public function service_class_exists(): void
    {
        $this->assertTrue(class_exists(ProductPricingLinkService::class));
        $svc = new ProductPricingLinkService;
        $this->assertTrue(method_exists($svc, 'quantityBreakMatrixForTemplate'));
        $this->assertTrue(method_exists($svc, 'listPriceLinesForTemplate'));
    }
}
