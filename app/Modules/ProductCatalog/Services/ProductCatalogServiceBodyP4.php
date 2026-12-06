<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\ProductCatalog\Support\OutboxPublisher;
use Illuminate\Database\QueryException;

trait ProductCatalogServiceBodyP4
{
    public function listVariants(?string $templateId = null, bool $onlyTrashed = false, bool $withAttributes = true)
    {
        $q = ProductVariant::query()->orderBy('sku');
        if ($onlyTrashed) {
            $q->onlyTrashed();
        }
        if ($templateId) {
            $q->where('product_template_id', $templateId);
        }

        $q->select([
            'product_variant_id',
            'tenant_id',
            'product_template_id',
            'sku',
            'barcode',
            'name_override',
            'is_active',
            'is_stockable',
            'valuation_method',
            'requires_batch',
            'requires_serial',
            'min_order_qty',
            'order_multiple',
            'image_url',
            'row_version',
            'created_at',
            'updated_at',
            'deleted_at',
        ]);

        $items = $q->get();
        if ($withAttributes) {
            $this->attachVariantAttributeValues($items);
        } else {
            foreach ($items as $item) {
                $item->setAttribute('attribute_values', []);
            }
        }

        return $items;
    }

    public function restoreVariant(string $variantId): ProductVariant
    {
        $variant = ProductVariant::onlyTrashed()->where('product_variant_id', $variantId)->firstOrFail();
        $variant->restore();
        $variant->update([
            'updated_by' => $this->actorId(),
            'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
        ]);

        return $variant->fresh();
    }

    public function createVariant(string $templateId, array $data): ProductVariant
    {
        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        return $this->createVariantInternal($template, $data);
    }

    public function updateVariant(string $variantId, array $data): ProductVariant
    {
        $variant = ProductVariant::where('product_variant_id', $variantId)->firstOrFail();

        if (array_key_exists('row_version', $data) && $data['row_version'] !== null) {
            $expected = (int) $data['row_version'];
            $current = (int) ($variant->row_version ?? 1);
            if ($expected !== $current) {
                throw new \RuntimeException(
                    'این واحد فروش توسط کاربر دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.',
                    409
                );
            }
        }

        if (isset($data['sku']) && $data['sku'] !== $variant->sku) {
            if (ProductVariant::where('sku', $data['sku'])->where('product_variant_id', '!=', $variantId)->exists()) {
                throw new \InvalidArgumentException('SKU تکراری است.');
            }
        }
        if (array_key_exists('is_active', $data) && ! (bool) $data['is_active'] && $variant->is_active) {
            $this->assertNoOpenDocumentOnVariant($variantId);
        }
        try {
            $variant->update([
                'sku' => $data['sku'] ?? $variant->sku,
                'barcode' => array_key_exists('barcode', $data) ? $data['barcode'] : $variant->barcode,
                'name_override' => array_key_exists('name_override', $data) ? $data['name_override'] : $variant->name_override,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $variant->is_active,
                'is_stockable' => array_key_exists('is_stockable', $data) ? $data['is_stockable'] : $variant->is_stockable,
                'valuation_method' => array_key_exists('valuation_method', $data) ? $data['valuation_method'] : $variant->valuation_method,
                'requires_batch' => array_key_exists('requires_batch', $data) ? (bool) $data['requires_batch'] : $variant->requires_batch,
                'requires_serial' => array_key_exists('requires_serial', $data) ? (bool) $data['requires_serial'] : $variant->requires_serial,
                'min_order_qty' => array_key_exists('min_order_qty', $data) ? $data['min_order_qty'] : $variant->min_order_qty,
                'order_multiple' => array_key_exists('order_multiple', $data) ? $data['order_multiple'] : $variant->order_multiple,
                'image_url' => array_key_exists('image_url', $data) ? $data['image_url'] : $variant->image_url,
                'updated_by' => $this->actorId(),
                'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
            ]);
        } catch (QueryException $e) {
            $this->rethrowUniqueAsValidation($e, 'SKU تکراری است.');
        }

        $fresh = $variant->fresh();
        OutboxPublisher::publish(
            (string) $variant->tenant_id,
            'product_variant',
            (string) $variant->product_variant_id,
            'product_catalog.variant.updated.v1',
            [
                'product_variant_id' => $variant->product_variant_id,
                'product_template_id' => $variant->product_template_id,
                'sku' => $fresh?->sku ?? $variant->sku,
                'row_version' => $fresh?->row_version ?? $variant->row_version,
            ]
        );

        return $fresh;
    }
}
