<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * Cross-flag and stockability rules for product templates (PC-DEBT-A02, PC-DEBT-C05).
 *
 * Interim hard-coded policy until a full behavioral product-type engine (A01) exists.
 */
class ProductTemplateFlagPolicy
{
    /**
     * @param  array<string, mixed>  $flags  Fully resolved effective flags
     *
     * @throws \InvalidArgumentException
     */
    public static function assertEffectiveFlags(array $flags): void
    {
        $stockable = (bool) ($flags['is_stockable'] ?? false);
        $service = (bool) ($flags['is_service'] ?? false);
        $digital = (bool) ($flags['is_digital'] ?? false);
        $license = (bool) ($flags['is_license'] ?? false);
        $subscription = (bool) ($flags['is_subscription'] ?? false);
        $manufacturable = (bool) ($flags['is_manufacturable'] ?? false);

        if ($service && $stockable) {
            throw new \InvalidArgumentException('محصول خدمتی نمی‌تواند موجودی‌پذیر باشد.');
        }

        if (($digital || $license) && $stockable) {
            throw new \InvalidArgumentException('محصول دیجیتال یا لایسنس نمی‌تواند موجودی‌پذیر باشد.');
        }

        if ($subscription && $stockable) {
            throw new \InvalidArgumentException('محصول اشتراکی نمی‌تواند موجودی‌پذیر باشد.');
        }

        if ($manufacturable && ! $stockable) {
            throw new \InvalidArgumentException('محصول قابل‌ساخت باید موجودی‌پذیر باشد.');
        }

        if ($service && $manufacturable) {
            throw new \InvalidArgumentException('خدمت نمی‌تواند هم‌زمان قابل‌ساخت باشد.');
        }

        if (($digital || $license) && $manufacturable) {
            throw new \InvalidArgumentException('محصول دیجیتال یا لایسنس نمی‌تواند قابل‌ساخت باشد.');
        }
    }

    /**
     * Batch/serial tracking is invalid for non-stock / service-like templates.
     *
     * @throws \InvalidArgumentException
     */
    public static function assertVariantTrackingAllowed(
        bool $templateStockable,
        bool $templateService,
        bool $templateDigital,
        bool $templateLicense,
        bool $requiresBatch,
        bool $requiresSerial
    ): void {
        if (! $requiresBatch && ! $requiresSerial) {
            return;
        }

        $nonStockNature = $templateService || $templateDigital || $templateLicense || ! $templateStockable;

        if ($nonStockNature) {
            throw new \InvalidArgumentException(
                'ردیابی بچ/سریال فقط برای کالای موجودی‌پذیر فیزیکی مجاز است.'
            );
        }
    }
}
