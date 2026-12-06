<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductKindPolicy;
use App\Modules\ProductCatalog\Services\ProductTemplateFlagPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogKindA01Test extends TestCase
{
    #[Test]
    public function service_kind_applies_non_stockable_defaults_and_passes_flag_policy(): void
    {
        $data = ProductKindPolicy::applyDefaults([
            'product_kind' => 'SERVICE',
            'code' => 'SVC-1',
            'name' => 'Service',
        ]);

        $this->assertFalse($data['is_stockable']);
        $this->assertTrue($data['is_service']);

        ProductTemplateFlagPolicy::assertEffectiveFlags($data);
        $this->assertTrue(true);
    }

    #[Test]
    public function manufactured_kind_requires_stockable(): void
    {
        $data = ProductKindPolicy::applyDefaults([
            'product_kind' => 'MANUFACTURED',
            'code' => 'MFG-1',
            'name' => 'Mfg',
            'base_uom_code' => 'EA',
        ]);

        $this->assertTrue($data['is_stockable']);
        $this->assertTrue($data['is_manufacturable']);
        ProductTemplateFlagPolicy::assertEffectiveFlags($data);
        $this->assertTrue(true);
    }

    #[Test]
    public function invalid_kind_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductKindPolicy::assertValid('NOPE');
    }
}
