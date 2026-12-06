<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * Cross-check valuation vs tracking flags (PC-DEBT-C02).
 */
class ProductValuationPolicy
{
    /**
     * @throws \InvalidArgumentException
     */
    public static function assertCompatible(
        null|int|string $valuationMethod,
        bool $requiresBatch,
        bool $requiresSerial,
    ): void {
        ProductValuationMethodCatalog::assertValid($valuationMethod);
        if ($valuationMethod === null || $valuationMethod === '') {
            return;
        }
        $m = (int) $valuationMethod;
        // Specific identification should track lot or serial
        if ($m === 4 && ! $requiresBatch && ! $requiresSerial) {
            throw new \InvalidArgumentException(
                'روش ارزش‌گذاری شناسایی ویژه نیازمند رهگیری بچ یا سریال است.'
            );
        }
    }
}
