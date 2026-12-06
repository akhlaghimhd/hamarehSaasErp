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

        return DB::transaction(function () use ($tenantId, $template, $data, $attrLines) {
            try {
                $variant = ProductVariant::create([
                    'product_variant_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $template->product_template_id,
                    'sku' => $data['sku'],
                    'barcode' => $data['barcode'] ?? null,
                    'name_override' => $data['name_override'] ?? null,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                    'is_stockable' => array_key_exists('is_stockable', $data) ? $data['is_stockable'] : $template->is_stockable,
                    'valuation_method' => $data['valuation_method'] ?? null,
                    'requires_batch' => (bool) ($data['requires_batch'] ?? false),
                    'requires_serial' => (bool) ($data['requires_serial'] ?? false),
                    'min_order_qty' => $data['min_order_qty'] ?? null,
                    'order_multiple' => $data['order_multiple'] ?? null,
                    'image_url' => $data['image_url'] ?? null,
                    'created_by' => $this->actorId(),
                    'row_version' => 1,
                ]);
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
