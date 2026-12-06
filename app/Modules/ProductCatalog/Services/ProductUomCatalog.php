<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * Unit of measure code catalog (PC-DEBT-A08 lite).
 * Free-string base_uom_code is constrained to this SSOT until a full
 * UOM master table + conversions ships (A08 full / A09).
 */
class ProductUomCatalog
{
    /** @var array<string, array{code: string, label_fa: string, label_en: string, kind: string}> */
    private const UOMS = [
        'EA' => ['code' => 'EA', 'label_fa' => 'عدد', 'label_en' => 'Each', 'kind' => 'count'],
        'SET' => ['code' => 'SET', 'label_fa' => 'ست', 'label_en' => 'Set', 'kind' => 'count'],
        'BOX' => ['code' => 'BOX', 'label_fa' => 'جعبه', 'label_en' => 'Box', 'kind' => 'pack'],
        'PK' => ['code' => 'PK', 'label_fa' => 'بسته', 'label_en' => 'Pack', 'kind' => 'pack'],
        'KG' => ['code' => 'KG', 'label_fa' => 'کیلوگرم', 'label_en' => 'Kilogram', 'kind' => 'weight'],
        'G' => ['code' => 'G', 'label_fa' => 'گرم', 'label_en' => 'Gram', 'kind' => 'weight'],
        'L' => ['code' => 'L', 'label_fa' => 'لیتر', 'label_en' => 'Litre', 'kind' => 'volume'],
        'ML' => ['code' => 'ML', 'label_fa' => 'میلی‌لیتر', 'label_en' => 'Millilitre', 'kind' => 'volume'],
        'M' => ['code' => 'M', 'label_fa' => 'متر', 'label_en' => 'Metre', 'kind' => 'length'],
        'CM' => ['code' => 'CM', 'label_fa' => 'سانتی‌متر', 'label_en' => 'Centimetre', 'kind' => 'length'],
        'HR' => ['code' => 'HR', 'label_fa' => 'ساعت', 'label_en' => 'Hour', 'kind' => 'time'],
        'DAY' => ['code' => 'DAY', 'label_fa' => 'روز', 'label_en' => 'Day', 'kind' => 'time'],
    ];

    /**
     * @return list<array{code: string, label_fa: string, label_en: string, kind: string}>
     */
    public static function all(): array
    {
        return array_values(self::UOMS);
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::UOMS);
    }

    public static function isValid(?string $code): bool
    {
        if ($code === null || $code === '') {
            return true; // nullable; service defaults to EA
        }

        return isset(self::UOMS[strtoupper($code)]);
    }

    public static function normalize(?string $code): string
    {
        if ($code === null || trim($code) === '') {
            return 'EA';
        }

        return strtoupper(trim($code));
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function assertValid(?string $code): void
    {
        if ($code === null || $code === '') {
            return;
        }
        if (! self::isValid($code)) {
            throw new \InvalidArgumentException('واحد اندازه‌گیری نامعتبر است.');
        }
    }
}
