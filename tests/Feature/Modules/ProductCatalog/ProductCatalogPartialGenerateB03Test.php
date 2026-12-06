<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductAttributeGenerateOptions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogPartialGenerateB03Test extends TestCase
{
    #[Test]
    public function normalizes_max_offset_limit(): void
    {
        $n = ProductAttributeGenerateOptions::normalize([
            'max_combos' => 9999,
            'offset' => 10,
            'limit' => 25,
        ]);
        $this->assertSame(ProductAttributeGenerateOptions::HARD_MAX, $n['max_combos']);
        $this->assertSame(10, $n['offset']);
        $this->assertSame(25, $n['limit']);
    }

    #[Test]
    public function default_max_is_500(): void
    {
        $n = ProductAttributeGenerateOptions::normalize([]);
        $this->assertSame(500, $n['max_combos']);
        $this->assertSame(0, $n['offset']);
        $this->assertNull($n['limit']);
    }
}
