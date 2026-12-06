<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-C04 — packing hierarchy validation (inner / outer / pallet).
 */
class ProductPackingPolicy
{
    /**
     * @param  array<string, mixed>  $data
     * @throws \InvalidArgumentException
     */
    public static function assertValid(array $data): void
    {
        foreach (['units_per_inner', 'inners_per_outer', 'outers_per_pallet'] as $k) {
            if (! array_key_exists($k, $data) || $data[$k] === null || $data[$k] === '') {
                continue;
            }
            if ((float) $data[$k] <= 0) {
                throw new \InvalidArgumentException('ضریب بسته‌بندی باید بزرگ‌تر از صفر باشد.');
            }
        }

        foreach (['inner_uom_code', 'outer_uom_code', 'pallet_uom_code'] as $uomKey) {
            if (! empty($data[$uomKey])) {
                ProductUomCatalog::assertValid((string) $data[$uomKey]);
            }
        }
    }
}
