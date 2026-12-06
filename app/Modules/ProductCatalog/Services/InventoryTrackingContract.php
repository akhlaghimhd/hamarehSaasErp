<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-C01 — Catalog-side contract for lot/serial expectations toward Inventory.
 *
 * Catalog declares requires_batch / requires_serial / requires_expiry.
 * Inventory must refuse movements that violate these flags (consumer duty).
 * This class is the SSOT documentation + validation used before persist.
 */
class InventoryTrackingContract
{
    /**
     * @param  array{
     *   is_stockable?: bool,
     *   requires_batch?: bool,
     *   requires_serial?: bool,
     *   requires_expiry?: bool,
     *   shelf_life_days?: int|null
     * }  $variant
     *
     * @throws \InvalidArgumentException
     */
    public static function assertCatalogSide(array $variant): void
    {
        $stockable = (bool) ($variant['is_stockable'] ?? true);
        $batch = (bool) ($variant['requires_batch'] ?? false);
        $serial = (bool) ($variant['requires_serial'] ?? false);
        $expiry = (bool) ($variant['requires_expiry'] ?? false);
        $days = $variant['shelf_life_days'] ?? null;

        if (($batch || $serial || $expiry) && ! $stockable) {
            throw new \InvalidArgumentException(
                'رهگیری بچ/سریال/انقضا فقط برای واحد فروش موجودی‌پذیر مجاز است.'
            );
        }

        if ($expiry && ($days === null || (int) $days <= 0)) {
            throw new \InvalidArgumentException(
                'با فعال بودن انقضا، تعداد روز عمر انبار باید بزرگ‌تر از صفر باشد.'
            );
        }

        if (! $expiry && $days !== null && (int) $days > 0) {
            // soft guidance: allow days without flag, Inventory may still use them
        }
    }

    /**
     * Snapshot for Inventory integration events / docs.
     *
     * @return array{requires_batch: bool, requires_serial: bool, requires_expiry: bool, shelf_life_days: int|null}
     */
    public static function snapshot(array $variant): array
    {
        return [
            'requires_batch' => (bool) ($variant['requires_batch'] ?? false),
            'requires_serial' => (bool) ($variant['requires_serial'] ?? false),
            'requires_expiry' => (bool) ($variant['requires_expiry'] ?? false),
            'shelf_life_days' => isset($variant['shelf_life_days']) ? (int) $variant['shelf_life_days'] : null,
        ];
    }
}
