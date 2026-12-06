<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-F03 — share modes for templates.
 * 1 = standalone (default)
 * 2 = shared_master (visible/reusable base)
 * 3 = company_extension (local shell linked to shared_master)
 */
class ProductCatalogSharePolicy
{
    public const MODE_STANDALONE = 1;

    public const MODE_SHARED_MASTER = 2;

    public const MODE_COMPANY_EXTENSION = 3;

    /** @return list<array{id: int, code: string, label_fa: string}> */
    public static function modes(): array
    {
        return [
            ['id' => self::MODE_STANDALONE, 'code' => 'standalone', 'label_fa' => 'مستقل'],
            ['id' => self::MODE_SHARED_MASTER, 'code' => 'shared_master', 'label_fa' => 'کاتالوگ اشتراکی (پایه)'],
            ['id' => self::MODE_COMPANY_EXTENSION, 'code' => 'company_extension', 'label_fa' => 'توسعه محلی شرکت'],
        ];
    }

    public static function assertValidMode(?int $mode): void
    {
        if ($mode === null) {
            return;
        }
        if (! in_array($mode, [self::MODE_STANDALONE, self::MODE_SHARED_MASTER, self::MODE_COMPANY_EXTENSION], true)) {
            throw new \InvalidArgumentException('حالت اشتراک کاتالوگ نامعتبر است.');
        }
    }
}
