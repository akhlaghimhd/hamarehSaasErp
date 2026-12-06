<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-C02 — valuation method SSOT for catalog side.
 * Inventory/Finance remain SoR for costing runs; catalog stores the declared method.
 *
 * 1 = Standard cost
 * 2 = Average / moving average
 * 3 = FIFO
 * 4 = Specific identification (lot/serial)
 */
class ProductValuationMethodCatalog
{
    /** @var array<int, array{id: int, code: string, label_fa: string, label_en: string}> */
    private const METHODS = [
        1 => ['id' => 1, 'code' => 'STANDARD', 'label_fa' => 'بهای استاندارد', 'label_en' => 'Standard cost'],
        2 => ['id' => 2, 'code' => 'AVERAGE', 'label_fa' => 'میانگین متحرک', 'label_en' => 'Moving average'],
        3 => ['id' => 3, 'code' => 'FIFO', 'label_fa' => 'FIFO', 'label_en' => 'FIFO'],
        4 => ['id' => 4, 'code' => 'SPECIFIC', 'label_fa' => 'شناسایی ویژه (بچ/سریال)', 'label_en' => 'Specific identification'],
    ];

    /** @return list<array{id: int, code: string, label_fa: string, label_en: string}> */
    public static function all(): array
    {
        return array_values(self::METHODS);
    }

    /** @return list<int> */
    public static function ids(): array
    {
        return array_keys(self::METHODS);
    }

    public static function isValid(null|int|string $id): bool
    {
        if ($id === null || $id === '') {
            return true;
        }

        return isset(self::METHODS[(int) $id]);
    }

    public static function label(null|int|string $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        return self::METHODS[(int) $id]['label_fa'] ?? null;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function assertValid(null|int|string $id): void
    {
        if ($id === null || $id === '') {
            return;
        }
        if (! self::isValid($id)) {
            throw new \InvalidArgumentException('روش ارزش‌گذاری نامعتبر است.');
        }
    }
}
