<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * PC-DEBT-A01 — Behavioral product kind / policy profiles.
 *
 * Kind is the policy key; flags remain stored for query/filter.
 * Applying a kind fills defaults; FlagPolicy still enforces legality.
 */
class ProductKindPolicy
{
    /**
     * @var array<string, array{
     *   code: string,
     *   label_fa: string,
     *   defaults: array<string, mixed>,
     *   required_fields: list<string>
     * }>
     */
    private const KINDS = [
        'GOODS' => [
            'code' => 'GOODS',
            'label_fa' => 'کالای فیزیکی',
            'defaults' => [
                'is_stockable' => true,
                'is_sellable' => true,
                'is_purchasable' => true,
                'is_service' => false,
                'is_digital' => false,
                'is_license' => false,
                'is_subscription' => false,
                'is_bundle' => false,
                'is_manufacturable' => false,
                'default_fulfillment_profile' => 1,
            ],
            'required_fields' => ['base_uom_code'],
        ],
        'SERVICE' => [
            'code' => 'SERVICE',
            'label_fa' => 'خدمت',
            'defaults' => [
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_service' => true,
                'is_digital' => false,
                'is_license' => false,
                'is_subscription' => false,
                'is_bundle' => false,
                'is_manufacturable' => false,
                'default_fulfillment_profile' => 4,
            ],
            'required_fields' => [],
        ],
        'DIGITAL' => [
            'code' => 'DIGITAL',
            'label_fa' => 'دیجیتال',
            'defaults' => [
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_service' => false,
                'is_digital' => true,
                'is_license' => false,
                'is_subscription' => false,
                'is_bundle' => false,
                'is_manufacturable' => false,
                'default_fulfillment_profile' => 3,
            ],
            'required_fields' => [],
        ],
        'LICENSE' => [
            'code' => 'LICENSE',
            'label_fa' => 'لایسنس',
            'defaults' => [
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_service' => false,
                'is_digital' => false,
                'is_license' => true,
                'is_subscription' => false,
                'is_bundle' => false,
                'is_manufacturable' => false,
                'default_fulfillment_profile' => 3,
            ],
            'required_fields' => [],
        ],
        'SUBSCRIPTION' => [
            'code' => 'SUBSCRIPTION',
            'label_fa' => 'اشتراک',
            'defaults' => [
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_service' => false,
                'is_digital' => false,
                'is_license' => false,
                'is_subscription' => true,
                'is_bundle' => false,
                'is_manufacturable' => false,
                'default_fulfillment_profile' => 3,
            ],
            'required_fields' => [],
        ],
        'BUNDLE' => [
            'code' => 'BUNDLE',
            'label_fa' => 'باندل',
            'defaults' => [
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_service' => false,
                'is_digital' => false,
                'is_license' => false,
                'is_subscription' => false,
                'is_bundle' => true,
                'is_manufacturable' => false,
                'default_fulfillment_profile' => 1,
            ],
            'required_fields' => [],
        ],
        'MANUFACTURED' => [
            'code' => 'MANUFACTURED',
            'label_fa' => 'ساختنی',
            'defaults' => [
                'is_stockable' => true,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_service' => false,
                'is_digital' => false,
                'is_license' => false,
                'is_subscription' => false,
                'is_bundle' => false,
                'is_manufacturable' => true,
                'default_fulfillment_profile' => 1,
            ],
            'required_fields' => ['base_uom_code'],
        ],
    ];

    /** @return list<array{code: string, label_fa: string}> */
    public static function all(): array
    {
        $out = [];
        foreach (self::KINDS as $k) {
            $out[] = ['code' => $k['code'], 'label_fa' => $k['label_fa']];
        }

        return $out;
    }

    public static function isValid(?string $kind): bool
    {
        if ($kind === null || $kind === '') {
            return true;
        }

        return isset(self::KINDS[strtoupper($kind)]);
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function assertValid(?string $kind): void
    {
        if ($kind === null || $kind === '') {
            return;
        }
        if (! self::isValid($kind)) {
            throw new \InvalidArgumentException('نوع سیاست محصول نامعتبر است.');
        }
    }

    /**
     * Merge kind defaults under explicit payload values (explicit wins).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applyDefaults(array $data): array
    {
        $kind = isset($data['product_kind']) ? strtoupper(trim((string) $data['product_kind'])) : '';
        if ($kind === '' || ! isset(self::KINDS[$kind])) {
            return $data;
        }

        $defaults = self::KINDS[$kind]['defaults'];
        foreach ($defaults as $key => $value) {
            if (! array_key_exists($key, $data) || $data[$key] === null) {
                $data[$key] = $value;
            }
        }
        $data['product_kind'] = $kind;

        foreach (self::KINDS[$kind]['required_fields'] as $field) {
            if (empty($data[$field])) {
                throw new \InvalidArgumentException("برای نوع {$kind} فیلد {$field} الزامی است.");
            }
        }

        return $data;
    }
}
