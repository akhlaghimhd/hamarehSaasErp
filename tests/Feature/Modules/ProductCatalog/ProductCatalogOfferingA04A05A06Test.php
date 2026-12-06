<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductOfferingMetadataPolicy;
use App\Modules\ProductCatalog\Services\ProductPackingPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogOfferingA04A05A06Test extends TestCase
{
    #[Test]
    public function subscription_requires_interval(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductOfferingMetadataPolicy::assertValid([
            'is_subscription' => true,
        ]);
    }

    #[Test]
    public function subscription_valid_with_month_interval(): void
    {
        ProductOfferingMetadataPolicy::assertValid([
            'is_subscription' => true,
            'subscription_interval_unit' => 'month',
            'subscription_interval_count' => 1,
            'subscription_trial_days' => 14,
        ]);
        $this->assertTrue(true);
    }

    #[Test]
    public function license_term_requires_days(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductOfferingMetadataPolicy::assertValid([
            'is_license' => true,
            'license_class' => 'term',
        ]);
    }

    #[Test]
    public function digital_requires_channel(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductOfferingMetadataPolicy::assertValid([
            'is_digital' => true,
        ]);
    }

    #[Test]
    public function packing_rejects_zero_factor(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductPackingPolicy::assertValid(['units_per_inner' => 0]);
    }

    #[Test]
    public function packing_accepts_positive_hierarchy(): void
    {
        ProductPackingPolicy::assertValid([
            'units_per_inner' => 12,
            'inners_per_outer' => 4,
            'outers_per_pallet' => 20,
            'inner_uom_code' => 'BOX',
        ]);
        $this->assertTrue(true);
    }
}
