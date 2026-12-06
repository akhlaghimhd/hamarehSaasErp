<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-H03 — catalog-side approval states (no full BPM engine).
 * 1=draft 2=pending 3=approved 4=rejected
 */
class ProductApprovalPolicy
{
    public const DRAFT = 1;

    public const PENDING = 2;

    public const APPROVED = 3;

    public const REJECTED = 4;

    /** @return list<array{id: int, code: string, label_fa: string}> */
    public static function statuses(): array
    {
        return [
            ['id' => self::DRAFT, 'code' => 'draft', 'label_fa' => 'پیش‌نویس'],
            ['id' => self::PENDING, 'code' => 'pending', 'label_fa' => 'در انتظار تأیید'],
            ['id' => self::APPROVED, 'code' => 'approved', 'label_fa' => 'تأیید شده'],
            ['id' => self::REJECTED, 'code' => 'rejected', 'label_fa' => 'رد شده'],
        ];
    }

    public static function assertTransition(int $from, int $to): void
    {
        $allowed = match ($from) {
            self::DRAFT => [self::PENDING],
            self::PENDING => [self::APPROVED, self::REJECTED, self::DRAFT],
            self::APPROVED => [self::DRAFT], // reopen for edit
            self::REJECTED => [self::DRAFT, self::PENDING],
            default => [],
        };

        if (! in_array($to, $allowed, true)) {
            throw new \InvalidArgumentException('انتقال وضعیت تأیید مجاز نیست.');
        }
    }
}
