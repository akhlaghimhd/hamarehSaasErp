<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductCatalogSharePolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogShareF03Test extends TestCase
{
    #[Test]
    public function modes_are_stable(): void
    {
        $this->assertSame(1, ProductCatalogSharePolicy::MODE_STANDALONE);
        $this->assertSame(2, ProductCatalogSharePolicy::MODE_SHARED_MASTER);
        $this->assertSame(3, ProductCatalogSharePolicy::MODE_COMPANY_EXTENSION);
        $this->assertCount(3, ProductCatalogSharePolicy::modes());
    }

    #[Test]
    public function rejects_invalid_mode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductCatalogSharePolicy::assertValidMode(9);
    }
}
