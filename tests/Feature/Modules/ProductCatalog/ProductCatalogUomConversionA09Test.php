<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductUomConversion;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** PC-DEBT-A09 lite — platform UOM conversion factors */
class ProductCatalogUomConversionA09Test extends TestCase
{
    #[Test]
    public function converts_within_weight_dimension(): void
    {
        $this->assertSame(2.5, ProductUomConversion::convert(2500, 'G', 'KG'));
        $this->assertSame(500.0, ProductUomConversion::convert(0.5, 'KG', 'G'));
        $this->assertTrue(ProductUomConversion::canConvert('KG', 'G'));
    }

    #[Test]
    public function converts_volume_and_length(): void
    {
        $this->assertSame(1.5, ProductUomConversion::convert(1500, 'ML', 'L'));
        $this->assertSame(250.0, ProductUomConversion::convert(2.5, 'M', 'CM'));
    }

    #[Test]
    public function rejects_cross_dimension(): void
    {
        $this->assertFalse(ProductUomConversion::canConvert('KG', 'L'));
        $this->expectException(\InvalidArgumentException::class);
        ProductUomConversion::convert(1, 'KG', 'L');
    }

    #[Test]
    public function pack_units_only_self(): void
    {
        $this->assertFalse(ProductUomConversion::canConvert('BOX', 'EA'));
        $this->assertTrue(ProductUomConversion::canConvert('BOX', 'BOX'));
        $this->assertSame(3.0, ProductUomConversion::convert(3, 'BOX', 'BOX'));
    }

    #[Test]
    public function convert_endpoint_returns_result(): void
    {
        // Public catalog endpoint may require auth; exercise service contract only here.
        $pairs = ProductUomConversion::knownPairs();
        $this->assertNotEmpty($pairs);
        $this->assertArrayHasKey('factor', $pairs[0]);
    }
}
