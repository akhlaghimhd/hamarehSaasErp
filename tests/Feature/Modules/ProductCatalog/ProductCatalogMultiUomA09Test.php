<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductUomCatalog;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PC-DEBT-A09 — multi-UOM codes are valid catalog members (unit-level; full HTTP covered by W0).
 */
class ProductCatalogMultiUomA09Test extends TestCase
{
    #[Test]
    public function sales_purchase_stock_uom_codes_are_valid_catalog_members(): void
    {
        foreach (['EA', 'BOX', 'PK', 'KG'] as $code) {
            $this->assertTrue(ProductUomCatalog::isValid($code), $code);
        }
        $this->assertSame('BOX', ProductUomCatalog::normalize('box'));
    }
}
