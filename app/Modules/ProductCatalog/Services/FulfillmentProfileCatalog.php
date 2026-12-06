<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * Named fulfillment profiles (PC-DEBT-A07).
 * Integer 1–5 stored on product_templates.default_fulfillment_profile;
 * this class is the SSOT for code + labels (no extra table in W0).
 */
class FulfillmentProfileCatalog
{
    /** @var array<int, array{id: int, code: string, label_fa: string, label_en: string}> */
    private const PROFILES = [
        1 => [
            'id' => 1,
            'code' => 'SHIP',
            'label_fa' => 'ارسال از انبار',
            'label_en' => 'Ship from stock',
        ],
        2 => [
            'id' => 2,
            'code' => 'PICKUP',
            'label_fa' => 'تحویل حضوری',
            'label_en' => 'Pickup',
        ],
        3 => [
            'id' => 3,
            'code' => 'DIGITAL',
            'label_fa' => 'تحویل دیجیتال',
            'label_en' => 'Digital delivery',
        ],
        4 => [
            'id' => 4,
            'code' => 'SERVICE',
            'label_fa' => 'اجرای خدمت',
            'label_en' => 'Service fulfillment',
        ],
        5 => [
            'id' => 5,
            'code' => 'DROPSHIP',
            'label_fa' => 'دراپ‌شیپ',
            'label_en' => 'Drop ship',
        ],
    ];

    /**
     * @return list<array{id: int, code: string, label_fa: string, label_en: string}>
     */
    public static function all(): array
    {
        return array_values(self::PROFILES);
    }

    public static function isValid(?int $id): bool
    {
        return $id !== null && isset(self::PROFILES[$id]);
    }

    public static function label(?int $id): ?string
    {
        if ($id === null || ! isset(self::PROFILES[$id])) {
            return null;
        }

        return self::PROFILES[$id]['label_fa'];
    }

    public static function code(?int $id): ?string
    {
        if ($id === null || ! isset(self::PROFILES[$id])) {
            return null;
        }

        return self::PROFILES[$id]['code'];
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function assertValid(?int $id): void
    {
        if ($id === null) {
            return;
        }
        if (! self::isValid($id)) {
            throw new \InvalidArgumentException('پروفایل fulfillment نامعتبر است.');
        }
    }
}
