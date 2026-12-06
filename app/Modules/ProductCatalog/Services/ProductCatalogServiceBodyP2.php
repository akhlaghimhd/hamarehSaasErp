<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Support\OutboxPublisher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProductCatalogServiceBodyP2
{
    public function createTemplate(array $data): ProductTemplate
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $actor = $this->actorId();
        $data = ProductKindPolicy::applyDefaults($data);
        ProductKindPolicy::assertValid($data['product_kind'] ?? null);
        $data = ProductOfferingMetadataPolicy::applyDefaults($data);
        ProductOfferingMetadataPolicy::assertValid($data);
        ProductPlanningPolicy::assertValid($data);

        return DB::transaction(function () use ($tenantId, $data, $actor) {
            if (ProductTemplate::where('code', $data['code'])->exists()) {
                throw new \InvalidArgumentException('کد قالب تکراری است.');
            }

            $payload = [
                'product_template_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_category_id' => $data['product_category_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'base_uom_code' => $data['base_uom_code'] ?? 'EA',
                'is_stockable' => array_key_exists('is_stockable', $data) ? (bool) $data['is_stockable'] : true,
                'is_purchasable' => array_key_exists('is_purchasable', $data) ? (bool) $data['is_purchasable'] : true,
                'is_sellable' => array_key_exists('is_sellable', $data) ? (bool) $data['is_sellable'] : true,
                'lifecycle_status' => $data['lifecycle_status'] ?? 1,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'created_by' => $actor,
                'row_version' => 1,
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
                'brand_name',
                'manufacturer_name',
                'mpn',
                'external_ref_system',
                'external_ref_key',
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
                'sales_uom_code',
                'purchase_uom_code',
                'stock_uom_code',
            ] as $optional) {
                if (array_key_exists($optional, $data)) {
                    $payload[$optional] = $data[$optional];
                }
            }

            $base = $payload['base_uom_code'] ?? 'EA';
            $payload['sales_uom_code'] = $payload['sales_uom_code'] ?? $base;
            $payload['purchase_uom_code'] = $payload['purchase_uom_code'] ?? $base;
            $payload['stock_uom_code'] = $payload['stock_uom_code'] ?? $base;

            try {
                $template = ProductTemplate::create($payload);
            } catch (QueryException $e) {
                $this->rethrowUniqueAsValidation($e, 'کد قالب تکراری است.');
            }

            if ($data['create_default_variant'] ?? true) {
                $this->createVariantInternal($template, [
                    'sku' => $data['default_sku'] ?? $data['code'],
                    'name_override' => $data['name'],
                    'is_active' => true,
                ]);
            }

            OutboxPublisher::publish(
                (string) $tenantId,
                'product_template',
                (string) $template->product_template_id,
                'product_catalog.template.created.v1',
                [
                    'product_template_id' => $template->product_template_id,
                    'code' => $template->code,
                    'name' => $template->name,
                    'lifecycle_status' => $template->lifecycle_status,
                ]
            );

            ProductChangeLogWriter::write(
                'template',
                (string) $template->product_template_id,
                'created',
                null,
                ['code' => $template->code, 'name' => $template->name],
                $actor
            );

            ProductTemplateCategorySync::ensurePrimary(
                (string) $template->product_template_id,
                $template->product_category_id ? (string) $template->product_category_id : null,
                $actor
            );

            return $template->load('category');
        });
    }
}
