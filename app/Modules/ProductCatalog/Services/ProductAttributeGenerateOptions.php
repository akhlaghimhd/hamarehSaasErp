<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-B03 — partial / capped generation options (sync path; async later).
 */
class ProductAttributeGenerateOptions
{
    public const DEFAULT_MAX = 500;

    public const HARD_MAX = 2000;

    /**
     * @param  array<string, mixed>  $options
     * @return array{max_combos: int, offset: int, limit: int|null}
     */
    public static function normalize(array $options): array
    {
        $max = isset($options['max_combos']) ? (int) $options['max_combos'] : self::DEFAULT_MAX;
        $max = max(1, min(self::HARD_MAX, $max));

        $offset = isset($options['offset']) ? max(0, (int) $options['offset']) : 0;
        $limit = array_key_exists('limit', $options) && $options['limit'] !== null
            ? max(1, min($max, (int) $options['limit']))
            : null;

        return [
            'max_combos' => $max,
            'offset' => $offset,
            'limit' => $limit,
        ];
    }
}
