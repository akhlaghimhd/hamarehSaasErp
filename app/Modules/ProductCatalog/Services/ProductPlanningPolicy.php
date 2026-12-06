<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-D06 / D07 — planning parameters + strategy (catalog side).
 * 1 = MTS (make-to-stock), 2 = MTO (make-to-order).
 */
class ProductPlanningPolicy
{
    public const STRATEGY_MTS = 1;

    public const STRATEGY_MTO = 2;

    /** @return list<array{id: int, code: string, label_fa: string}> */
    public static function strategies(): array
    {
        return [
            ['id' => self::STRATEGY_MTS, 'code' => 'MTS', 'label_fa' => 'تولید برای انبار (MTS)'],
            ['id' => self::STRATEGY_MTO, 'code' => 'MTO', 'label_fa' => 'تولید بر اساس سفارش (MTO)'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @throws \InvalidArgumentException
     */
    public static function assertValid(array $data): void
    {
        if (array_key_exists('planning_strategy', $data) && $data['planning_strategy'] !== null && $data['planning_strategy'] !== '') {
            $s = (int) $data['planning_strategy'];
            if (! in_array($s, [self::STRATEGY_MTS, self::STRATEGY_MTO], true)) {
                throw new \InvalidArgumentException('استراتژی برنامه‌ریزی نامعتبر است.');
            }
        }

        foreach (['lead_time_days' => 'زمان تأمین', 'safety_stock_qty' => 'موجودی ایمنی', 'reorder_point_qty' => 'نقطه سفارش'] as $key => $label) {
            if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
                continue;
            }
            if ((float) $data[$key] < 0) {
                throw new \InvalidArgumentException("{$label} نمی‌تواند منفی باشد.");
            }
        }
    }
}
