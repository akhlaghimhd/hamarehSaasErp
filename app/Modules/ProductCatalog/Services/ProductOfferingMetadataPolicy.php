<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-A04 / A05 / A06 — catalog-side offering metadata validation.
 * Billing/key issuance remain outside ProductCatalog.
 */
class ProductOfferingMetadataPolicy
{
    private const INTERVAL_UNITS = ['day', 'week', 'month', 'year'];

    private const LICENSE_CLASSES = ['perpetual', 'term', 'seat'];

    private const DELIVERY_CHANNELS = ['download', 'stream', 'email', 'api'];

    /**
     * Apply safe defaults before assert (does not override explicit values).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applyDefaults(array $data): array
    {
        $isDig = (bool) ($data['is_digital'] ?? false);
        $isLic = (bool) ($data['is_license'] ?? false);
        $isSub = (bool) ($data['is_subscription'] ?? false);

        if ($isDig && empty($data['digital_delivery_channel'])) {
            $data['digital_delivery_channel'] = 'download';
        }
        if ($isLic && empty($data['license_class'])) {
            $data['license_class'] = 'perpetual';
        }
        if ($isSub) {
            if (empty($data['subscription_interval_unit'])) {
                $data['subscription_interval_unit'] = 'month';
            }
            if (empty($data['subscription_interval_count'])) {
                $data['subscription_interval_count'] = 1;
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @throws \InvalidArgumentException
     */
    public static function assertValid(array $data): void
    {
        $isSub = (bool) ($data['is_subscription'] ?? false);
        $isLic = (bool) ($data['is_license'] ?? false);
        $isDig = (bool) ($data['is_digital'] ?? false);

        if (isset($data['subscription_interval_unit']) && $data['subscription_interval_unit'] !== null && $data['subscription_interval_unit'] !== '') {
            $u = strtolower((string) $data['subscription_interval_unit']);
            if (! in_array($u, self::INTERVAL_UNITS, true)) {
                throw new \InvalidArgumentException('واحد دوره اشتراک نامعتبر است.');
            }
        }

        if ($isSub) {
            $unit = $data['subscription_interval_unit'] ?? null;
            $count = $data['subscription_interval_count'] ?? null;
            if ($unit === null || $unit === '' || $count === null || (int) $count < 1) {
                throw new \InvalidArgumentException('برای محصول اشتراکی، واحد و تعداد دوره الزامی است.');
            }
        }

        if (isset($data['license_class']) && $data['license_class'] !== null && $data['license_class'] !== '') {
            $c = strtolower((string) $data['license_class']);
            if (! in_array($c, self::LICENSE_CLASSES, true)) {
                throw new \InvalidArgumentException('طبقه لایسنس نامعتبر است.');
            }
        }

        if ($isLic) {
            $class = isset($data['license_class']) ? strtolower((string) $data['license_class']) : '';
            if ($class === '') {
                throw new \InvalidArgumentException('برای محصول لایسنس، طبقه لایسنس الزامی است.');
            }
            if ($class === 'term') {
                $days = $data['license_term_days'] ?? null;
                if ($days === null || (int) $days < 1) {
                    throw new \InvalidArgumentException('لایسنس مدت‌دار نیاز به تعداد روز دارد.');
                }
            }
        }

        if (isset($data['digital_delivery_channel']) && $data['digital_delivery_channel'] !== null && $data['digital_delivery_channel'] !== '') {
            $ch = strtolower((string) $data['digital_delivery_channel']);
            if (! in_array($ch, self::DELIVERY_CHANNELS, true)) {
                throw new \InvalidArgumentException('کانال تحویل دیجیتال نامعتبر است.');
            }
        }

        if ($isDig) {
            $ch = $data['digital_delivery_channel'] ?? null;
            if ($ch === null || $ch === '') {
                throw new \InvalidArgumentException('برای محصول دیجیتال، کانال تحویل الزامی است.');
            }
        }
    }

    /** @return array{interval_units: list<string>, license_classes: list<string>, delivery_channels: list<string>} */
    public static function catalogs(): array
    {
        return [
            'interval_units' => self::INTERVAL_UNITS,
            'license_classes' => self::LICENSE_CLASSES,
            'delivery_channels' => self::DELIVERY_CHANNELS,
        ];
    }
}
