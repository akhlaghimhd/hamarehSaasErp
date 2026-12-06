<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\ProductCatalog\Support\OutboxPublisher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait ProductCatalogServiceBodyP5
{
    public function deleteVariant(string $variantId): void
    {
        $variant = ProductVariant::where('product_variant_id', $variantId)->firstOrFail();
        $this->assertNoOpenDocumentOnVariant($variantId);
        $variant->update([
            'deleted_by' => $this->actorId(),
            'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
        ]);
        $variant->delete();

        OutboxPublisher::publish(
            (string) $variant->tenant_id,
            'product_variant',
            (string) $variant->product_variant_id,
            'product_catalog.variant.deleted.v1',
            [
                'product_variant_id' => $variant->product_variant_id,
                'product_template_id' => $variant->product_template_id,
                'sku' => $variant->sku,
            ]
        );
    }

    public function forceDeleteVariant(string $variantId): void
    {
        $variant = ProductVariant::onlyTrashed()->where('product_variant_id', $variantId)->firstOrFail();
        $this->assertNoOpenDocumentOnVariant($variantId, true);
        DB::transaction(function () use ($variant, $variantId) {
            if (Schema::hasTable('product_variant_attribute_values')) {
                DB::table('product_variant_attribute_values')->where('product_variant_id', $variantId)->delete();
            }
            $variant->forceDelete();
        });
    }

    private function actorId(): ?string
    {
        $id = Auth::id();

        return $id !== null ? (string) $id : null;
    }

    private function rethrowUniqueAsValidation(QueryException $e, string $message): void
    {
        if (str_contains(strtolower($e->getMessage()), 'unique') || (string) $e->getCode() === '23505') {
            throw new \InvalidArgumentException($message);
        }
        throw $e;
    }

    private function assertNoOpenDocumentOnVariant(string $variantId, bool $includeSoftDeletedDocs = false): void
    {
        CrossModuleVariantUsageGuard::assertDeletable($variantId, $includeSoftDeletedDocs);
    }

    /**
     * PC-DEBT-B08 — inherit selected template defaults when payload omits them.
     *
     * @return array<string, mixed>
     */
    private function inheritTemplateDefaults(ProductTemplate $template, array $data): array
    {
        $payload = [
            'is_stockable' => array_key_exists('is_stockable', $data)
                ? $data['is_stockable']
                : ($template->is_stockable ?? true),
            'valuation_method' => $data['valuation_method']
                ?? ($template->valuation_method ?? null),
            'requires_batch' => array_key_exists('requires_batch', $data)
                ? (bool) $data['requires_batch']
                : (bool) ($template->requires_batch ?? false),
            'requires_serial' => array_key_exists('requires_serial', $data)
                ? (bool) $data['requires_serial']
                : (bool) ($template->requires_serial ?? false),
            'min_order_qty' => array_key_exists('min_order_qty', $data)
                ? $data['min_order_qty']
                : ($template->min_order_qty ?? null),
            'order_multiple' => array_key_exists('order_multiple', $data)
                ? $data['order_multiple']
                : ($template->order_multiple ?? null),
        ];

        // Optional physical/weight fields when both sides have columns
        foreach (['weight_net', 'weight_gross', 'weight_uom_code', 'volume', 'volume_uom_code'] as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            } elseif (Schema::hasColumn('product_variants', $field) && Schema::hasColumn('product_templates', $field)) {
                $payload[$field] = $template->{$field} ?? null;
            }
        }

        return $payload;
    }

    private function createVariantInternal(ProductTemplate $template, array $data): ProductVariant
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        if (ProductVariant::where('sku', $data['sku'])->exists()) {
            throw new \InvalidArgumentException('SKU تکراری است.');
        }

        $attrLines = $data['attribute_values'] ?? [];
        if (! is_array($attrLines)) {
            $attrLines = [];
        }
        if ($attrLines !== []) {
            AttributeCombinationPolicy::assertUniqueOnTemplate(
                (string) $template->product_template_id,
                $attrLines
            );
            if (ComboExclusionPolicy::isExcluded(
                (string) $template->product_template_id,
                AttributeCombinationPolicy::normalizeValueIds($attrLines)
            )) {
                throw new \InvalidArgumentException('این ترکیب ویژگی برای قالب ممنوع شده است.');
            }
        }

        $inherited = $this->inheritTemplateDefaults($template, $data);

        return DB::transaction(function () use ($tenantId, $template, $data, $attrLines, $inherited) {
            try {
                $create = [
                    'product_variant_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $template->product_template_id,
                    'sku' => $data['sku'],
                    'barcode' => $data['barcode'] ?? null,
                    'name_override' => $data['name_override'] ?? null,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                    'is_stockable' => $inherited['is_stockable'],
                    'valuation_method' => $inherited['valuation_method'],
                    'requires_batch' => $inherited['requires_batch'],
                    'requires_serial' => $inherited['requires_serial'],
                    'min_order_qty' => $inherited['min_order_qty'],
                    'order_multiple' => $inherited['order_multiple'],
                    'image_url' => $data['image_url'] ?? null,
                    'created_by' => $this->actorId(),
                    'row_version' => 1,
                ];
                foreach (['weight_net', 'weight_gross', 'weight_uom_code', 'volume', 'volume_uom_code'] as $field) {
                    if (array_key_exists($field, $inherited) && Schema::hasColumn('product_variants', $field)) {
                        $create[$field] = $inherited[$field];
                    }
                }

                $variant = ProductVariant::create($create);
            } catch (QueryException $e) {
                $this->rethrowUniqueAsValidation($e, 'SKU تکراری است.');
            }

            if ($attrLines !== [] && Schema::hasTable('product_variant_attribute_values')) {
                foreach ($attrLines as $line) {
                    if (! is_array($line)) {
                        continue;
                    }
                    $attrId = $line['product_attribute_id'] ?? null;
                    $valId = $line['product_attribute_value_id'] ?? null;
                    if (! $attrId || ! $valId) {
                        continue;
                    }
                    DB::table('product_variant_attribute_values')->insert([
                        'product_variant_attribute_value_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_variant_id' => $variant->product_variant_id,
                        'product_attribute_id' => $attrId,
                        'product_attribute_value_id' => $valId,
                        'row_version' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            OutboxPublisher::publish(
                (string) $tenantId,
                'product_variant',
                (string) $variant->product_variant_id,
                'product_catalog.variant.created.v1',
                [
                    'product_variant_id' => $variant->product_variant_id,
                    'product_template_id' => $variant->product_template_id,
                    'sku' => $variant->sku,
                ]
            );

            return $variant;
        });
    }
}
