<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-G01 — media kinds / drivers / size limits (catalog side).
 * Full CDN/DAM remains infrastructure; this locks allowed values.
 */
class ProductMediaPolicy
{
    public const KINDS = ['image', 'document', 'video_url'];

    public const DRIVERS = ['local', 's3', 'cdn_url'];

    public const MAX_IMAGE_BYTES = 5_242_880; // 5 MiB

    public const MAX_DOCUMENT_BYTES = 20_971_520; // 20 MiB

    public const ALLOWED_IMAGE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    /**
     * @param  array<string, mixed>  $data
     * @throws \InvalidArgumentException
     */
    public static function assertValid(array $data): void
    {
        $kind = isset($data['media_kind']) ? strtolower((string) $data['media_kind']) : 'image';
        if (! in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('نوع رسانه نامعتبر است.');
        }

        if (isset($data['storage_driver']) && $data['storage_driver'] !== null && $data['storage_driver'] !== '') {
            $drv = strtolower((string) $data['storage_driver']);
            if (! in_array($drv, self::DRIVERS, true)) {
                throw new \InvalidArgumentException('درایور ذخیره‌سازی رسانه نامعتبر است.');
            }
        }

        if (isset($data['mime_type']) && $data['mime_type'] && $kind === 'image') {
            if (! in_array(strtolower((string) $data['mime_type']), self::ALLOWED_IMAGE_MIMES, true)) {
                throw new \InvalidArgumentException('فرمت تصویر مجاز نیست.');
            }
        }

        if (isset($data['byte_size']) && $data['byte_size'] !== null) {
            $size = (int) $data['byte_size'];
            $max = $kind === 'document' ? self::MAX_DOCUMENT_BYTES : self::MAX_IMAGE_BYTES;
            if ($size < 0 || $size > $max) {
                throw new \InvalidArgumentException('حجم فایل از سقف مجاز بیشتر است.');
            }
        }
    }

    /** @return array{kinds: list<string>, drivers: list<string>, max_image_bytes: int, max_document_bytes: int, allowed_image_mimes: list<string>} */
    public static function catalog(): array
    {
        return [
            'kinds' => self::KINDS,
            'drivers' => self::DRIVERS,
            'max_image_bytes' => self::MAX_IMAGE_BYTES,
            'max_document_bytes' => self::MAX_DOCUMENT_BYTES,
            'allowed_image_mimes' => self::ALLOWED_IMAGE_MIMES,
        ];
    }
}
