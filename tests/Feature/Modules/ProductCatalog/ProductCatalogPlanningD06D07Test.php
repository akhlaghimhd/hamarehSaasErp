<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductPlanningPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogPlanningD06D07Test extends TestCase
{
    #[Test]
    public function rejects_invalid_strategy(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductPlanningPolicy::assertValid(['planning_strategy' => 9]);
    }

    #[Test]
    public function accepts_mts_with_lead_time(): void
    {
        ProductPlanningPolicy::assertValid([
            'planning_strategy' => ProductPlanningPolicy::STRATEGY_MTS,
            'lead_time_days' => 5,
            'safety_stock_qty' => 10,
            'reorder_point_qty' => 20,
        ]);
        $this->assertTrue(true);
    }

    #[Test]
    public function rejects_negative_safety_stock(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductPlanningPolicy::assertValid(['safety_stock_qty' => -1]);
    }
}
