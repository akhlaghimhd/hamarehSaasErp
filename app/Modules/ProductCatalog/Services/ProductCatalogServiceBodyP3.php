<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\ProductCatalog\Support\OutboxPublisher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

trait ProductCatalogServiceBodyP3
{
    public function updateTemplate(string $id, array $data): ProductTemplate
    {
        $template = ProductTemplate::where('product_template_id', $id)->firstOrFail();

        if (array_key_exists('row_version', $data) && $data['row_version'] !== null) {
            $expected = (int) $data['row_version'];
            $current = (int) ($template->row_version ?? 1);
            if ($expected !== $current) {
                throw new \RuntimeException(
                    'این محصول توسط کاربر دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.',
                    409
                );
            }
        }

        if (isset($data['code']) && $data['code'] !== $template->code) {
            if (ProductTemplate::where('code', $data['code'])->where('product_template_id', '!=', $id)->exists()) {
                throw new \InvalidArgumentException('کد قالب تکراری است.');
            }
        }

        // Merge current values for policy checks on partial updates.
        $merged = array_merge($template->toArray(), $data);
        if (array_key_exists('product_kind', $data) || array_key_exists('is_bundle', $data) || array_key_exists('is_service', $data)) {
            $merged = ProductKindPolicy::applyDefaults($merged);
            ProductKindPolicy::assertValid($merged['product_kind'] ?? null);
        }
        $merged = ProductOfferingMetadataPolicy::applyDefaults($merged);
        ProductOfferingMetadataPolicy::assertValid($merged);
        ProductPlanningPolicy::assertValid($merged);

        // Persist policy defaults that may have been filled.
        foreach (['license_class', 'digital_delivery_channel', 'subscription_interval_unit', 'subscription_interval_count'] as $k) {
            if (! array_key_exists($k, $data) && array_key_exists($k, $merged) && $merged[$k] !== null) {
                // only inject when related flags turn on in this request
            }
            if (array_key_exists($k, $merged) && ! array_key_exists($k, $data)) {
                if ((bool) ($data['is_license'] ?? false) || (bool) ($data['is_digital'] ?? false) || (bool) ($data['is_subscription'] ?? false)) {
                    $data[$k] = $merged[$k];
                }
            }
        }

        $fill = [
            'product_category_id' => array_key_exists('product_category_id', $data) ? $data['product_category_id'] : $template->product_category_id,
            'code' => $data['code'] ?? $template->code,
            'name' => $data['name'] ?? $template->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $template->description,
            'base_uom_code' => $data['base_uom_code'] ?? $template->base_uom_code,
            'is_stockable' => array_key_exists('is_stockable', $data) ? (bool) $data['is_stockable'] : $template->is_stockable,
            'is_purchasable' => array_key_exists('is_purchasable', $data) ? (bool) $data['is_purchasable'] : $template->is_purchasable,
            'is_sellable' => array_key_exists('is_sellable', $data) ? (bool) $data['is_sellable'] : $template->is_sellable,
            'lifecycle_status' => array_key_exists('lifecycle_status', $data) ? $data['lifecycle_status'] : $template->lifecycle_status,
            'updated_by' => $this->actorId(),
            'row_version' => ((int) ($template->row_version ?? 1)) + 1,
        ];
        foreach ([
            'is_manufacturable',
            'is_service',
            'is_digital',
            'is_license',
            'is_subscription',
            'is_bundle',
            'tax_category_code',
            'default_fulfillment_profile',
            'is_active',
            'brand_name',
            'manufacturer_name',
            'mpn',
            'external_ref_system',
            'external_ref_key',
            'sales_uom_code',
            'purchase_uom_code',
            'stock_uom_code',
            'product_kind',
            'subscription_interval_unit',
            'subscription_interval_count',
            'subscription_trial_days',
            'license_class',
            'license_term_days',
            'digital_delivery_channel',
            'digital_asset_ref',
            'planning_strategy',
            'lead_time_days',
            'safety_stock_qty',
            'reorder_point_qty',
        ] as $optional) {
            if (array_key_exists($optional, $data)) {
                $fill[$optional] = $data[$optional];
            }
        }
        $template->fill($fill);
        try {
            $template->save();
        } catch (QueryException $e) {
            $this->rethrowUniqueAsValidation($e, 'کد قالب تکراری است.');
        }

        $fresh = $template->fresh(['category']);
        OutboxPublisher::publish(
            (string) $template->tenant_id,
            'product_template',
            (string) $template->product_template_id,
            'product_catalog.template.updated.v1',
            [
                'product_template_id' => $template->product_template_id,
                'code' => $fresh?->code ?? $template->code,
                'lifecycle_status' => $fresh?->lifecycle_status ?? $template->lifecycle_status,
                'row_version' => $fresh?->row_version ?? $template->row_version,
            ]
        );

        if (array_key_exists('product_category_id', $data)) {
            ProductTemplateCategorySync::ensurePrimary(
                (string) $template->product_template_id,
                $fresh?->product_category_id ? (string) $fresh->product_category_id : null,
                $this->actorId()
            );
        }

        return $fresh;
    }

    public function deleteTemplate(string $id): void
    {
        $template = ProductTemplate::where('product_template_id', $id)->firstOrFail();

        $variantIds = ProductVariant::where('product_template_id', $template->product_template_id)
            ->pluck('product_variant_id');
        foreach ($variantIds as $vid) {
            $this->assertNoOpenDocumentOnVariant((string) $vid);
        }

        $actor = $this->actorId();
        DB::transaction(function () use ($template, $actor) {
            ProductVariant::where('product_template_id', $template->product_template_id)->get()->each(
                function (ProductVariant $variant) use ($actor) {
                    $variant->update([
                        'deleted_by' => $actor,
                        'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
                    ]);
                    $variant->delete();
                }
            );
            $template->update([
                'deleted_by' => $actor,
                'row_version' => ((int) ($template->row_version ?? 1)) + 1,
            ]);
            $template->delete();
        });

        OutboxPublisher::publish(
            (string) $template->tenant_id,
            'product_template',
            (string) $template->product_template_id,
            'product_catalog.template.deleted.v1',
            [
                'product_template_id' => $template->product_template_id,
                'code' => $template->code,
            ]
        );
    }
}
