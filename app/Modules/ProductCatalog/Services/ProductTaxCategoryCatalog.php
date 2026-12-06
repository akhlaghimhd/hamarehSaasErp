<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * Tax category code catalog (PC-DEBT-E04 lite).
 * Constrains free-string tax_category_code until a full tax master
 * (rates, jurisdiction) lives in Finance/Tax module.
 */
class ProductTaxCategoryCatalog
{
    /** @var array<string, array{code: string, label_fa: string, label_en: string}> */
    private const CATEGORIES = [
        'STD' => ['code' => 'STD', 'label_fa' => 'مالیات استاندارد', 'label_en' => 'Standard VAT'],
        'RED' => ['code' => 'RED', 'label_fa' => 'نرخ کاهش‌یافته', 'label_en' => 'Reduced rate'],
        'ZERO' => ['code' => 'ZERO', 'label_fa' => 'نرخ صفر', 'label_en' => 'Zero rate'],
        'EXEMPT' => ['code' => 'EXEMPT', 'label_fa' => 'معاف', 'label_en' => 'Exempt'],
        'EXPORT' => ['code' => 'EXPORT', 'label_fa' => 'صادرات', 'label_en' => 'Export'],
        'NONE' => ['code' => 'NONE', 'label_fa' => 'بدون مالیات', 'label_en' => 'Non-taxable'],
    ];

    /**
     * @return list<array{code: string, label_fa: string, label_en: string}>
     */
    public static function all(): array
    {
        return array_values(self::CATEGORIES);
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::CATEGORIES);
    }

    public static function isValid(?string $code): bool
    {
        if ($code === null || $code === '') {
            return true;
        }

        return isset(self::CATEGORIES[strtoupper($code)]);
    }

    public static function normalize(?string $code): ?string
    {
        if ($code === null || trim($code) === '') {
            return null;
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
            throw new \InvalidArgumentException('دسته مالیاتی نامعتبر است.');
        }
    }
}
