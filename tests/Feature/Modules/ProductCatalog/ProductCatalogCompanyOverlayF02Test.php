<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductVariantCompanyOverlayService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogCompanyOverlayF02Test extends TestCase
{
    #[Test]
    public function service_class_exists(): void
    {
        $this->assertTrue(class_exists(ProductVariantCompanyOverlayService::class));
    }
}
