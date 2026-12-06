<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * Platform UOM conversions within the same dimension (PC-DEBT-A09 lite).
 * Pack-level tenant factors (e.g. BOX=12 EA) remain a later extension.
 */
class ProductUomConversion
{
    /**
     * Base factor to SI-ish root per kind.
     * count: EA=1; weight: G=1; volume: ML=1; length: CM=1; time: HR=1
     *
     * @var array<string, array{kind: string, to_base: float}>
     */
    private const FACTORS = [
        'EA' => ['kind' => 'count', 'to_base' => 1.0],
        'SET' => ['kind' => 'count', 'to_base' => 1.0],
        'BOX' => ['kind' => 'pack', 'to_base' => 1.0],
        'PK' => ['kind' => 'pack', 'to_base' => 1.0],
        'G' => ['kind' => 'weight', 'to_base' => 1.0],
        'KG' => ['kind' => 'weight', 'to_base' => 1000.0],
        'ML' => ['kind' => 'volume', 'to_base' => 1.0],
        'L' => ['kind' => 'volume', 'to_base' => 1000.0],
        'CM' => ['kind' => 'length', 'to_base' => 1.0],
        'M' => ['kind' => 'length', 'to_base' => 100.0],
        'HR' => ['kind' => 'time', 'to_base' => 1.0],
        'DAY' => ['kind' => 'time', 'to_base' => 24.0],
    ];

    public static function canConvert(string $from, string $to): bool
    {
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to));
        if (! isset(self::FACTORS[$from], self::FACTORS[$to])) {
            return false;
        }
        if (self::FACTORS[$from]['kind'] !== self::FACTORS[$to]['kind']) {
            return false;
        }
        // pack units are not interconvertible without tenant pack size
        if (self::FACTORS[$from]['kind'] === 'pack') {
            return $from === $to;
        }

        return true;
    }

    /**
     * Convert quantity from one UOM to another.
     *
     * @throws \InvalidArgumentException
     */
    public static function convert(float $qty, string $from, string $to): float
    {
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to));

        if ($from === $to) {
            return $qty;
        }

        if (! self::canConvert($from, $to)) {
            throw new \InvalidArgumentException(
                'تبدیل واحد اندازه‌گیری بین این دو واحد پشتیبانی نمی‌شود.'
            );
        }

        $base = $qty * self::FACTORS[$from]['to_base'];

        return $base / self::FACTORS[$to]['to_base'];
    }

    /**
     * Factor: multiply qty in $from by this to get qty in $to.
     *
     * @throws \InvalidArgumentException
     */
    public static function factor(string $from, string $to): float
    {
        return self::convert(1.0, $from, $to);
    }

    /**
     * @return list<array{from: string, to: string, factor: float, kind: string}>
     */
    public static function knownPairs(): array
    {
        $out = [];
        $codes = array_keys(self::FACTORS);
        foreach ($codes as $from) {
            foreach ($codes as $to) {
                if ($from === $to) {
                    continue;
                }
                if (! self::canConvert($from, $to)) {
                    continue;
                }
                $out[] = [
                    'from' => $from,
                    'to' => $to,
                    'factor' => self::factor($from, $to),
                    'kind' => self::FACTORS[$from]['kind'],
                ];
            }
        }

        return $out;
    }
}
