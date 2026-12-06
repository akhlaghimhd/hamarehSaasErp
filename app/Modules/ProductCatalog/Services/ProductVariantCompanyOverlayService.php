<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\ProductCatalog\Models\ProductVariantCompanyOverlay;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PC-DEBT-F02 — per-company SKU/barcode/name overlay on a variant.
 */
class ProductVariantCompanyOverlayService
{
    /** @return list<ProductVariantCompanyOverlay> */
    public function listForVariant(string $variantId): array
    {
        ProductVariant::where('product_variant_id', $variantId)->firstOrFail();
        if (! Schema::hasTable('product_variant_company_overlays')) {
            return [];
        }

        return ProductVariantCompanyOverlay::query()
            ->where('product_variant_id', $variantId)
            ->orderBy('company_id')
            ->get()
            ->all();
    }

    public function upsert(string $variantId, array $data): ProductVariantCompanyOverlay
    {
        ProductVariant::where('product_variant_id', $variantId)->firstOrFail();
        if (! Schema::hasTable('product_variant_company_overlays')) {
            throw new \RuntimeException('جدول overlay شرکت هنوز migrate نشده است.');
        }

        $companyId = (string) ($data['company_id'] ?? '');
        if ($companyId === '' || ! Str::isUuid($companyId)) {
            throw new \InvalidArgumentException('شناسه شرکت نامعتبر است.');
        }

        $localSku = isset($data['local_sku']) ? trim((string) $data['local_sku']) : null;
        $localBarcode = isset($data['local_barcode']) ? trim((string) $data['local_barcode']) : null;
        $localName = isset($data['local_name']) ? trim((string) $data['local_name']) : null;

        if (($localSku === null || $localSku === '') && ($localBarcode === null || $localBarcode === '') && ($localName === null || $localName === '')) {
            throw new \InvalidArgumentException('حداقل یکی از SKU محلی، بارکد محلی یا نام محلی الزامی است.');
        }

        $tenantId = TenantContext::getInstance()->getTenantId();
        $actor = Auth::id() ? (string) Auth::id() : null;

        return DB::transaction(function () use ($tenantId, $variantId, $companyId, $localSku, $localBarcode, $localName, $data, $actor) {
            if ($localSku !== null && $localSku !== '') {
                $dup = ProductVariantCompanyOverlay::query()
                    ->where('company_id', $companyId)
                    ->where('local_sku', $localSku)
                    ->where('product_variant_id', '!=', $variantId)
                    ->exists();
                if ($dup) {
                    throw new \InvalidArgumentException('SKU محلی در این شرکت تکراری است.');
                }
            }

            $row = ProductVariantCompanyOverlay::withTrashed()
                ->where('product_variant_id', $variantId)
                ->where('company_id', $companyId)
                ->first();

            if ($row && $row->trashed()) {
                $row->restore();
            }

            if (! $row) {
                $row = new ProductVariantCompanyOverlay([
                    'product_variant_company_overlay_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_variant_id' => $variantId,
                    'company_id' => $companyId,
                    'created_by' => $actor,
                    'row_version' => 1,
                ]);
            }

            $row->local_sku = $localSku !== '' ? $localSku : null;
            $row->local_barcode = $localBarcode !== '' ? $localBarcode : null;
            $row->local_name = $localName !== '' ? $localName : null;
            $row->is_active = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
            $row->updated_by = $actor;
            $row->row_version = ((int) ($row->row_version ?? 1)) + ($row->exists ? 1 : 0);
            if (! $row->exists) {
                $row->row_version = 1;
            }
            $row->save();

            return $row->fresh();
        });
    }

    public function delete(string $variantId, string $companyId): void
    {
        ProductVariant::where('product_variant_id', $variantId)->firstOrFail();
        $row = ProductVariantCompanyOverlay::query()
            ->where('product_variant_id', $variantId)
            ->where('company_id', $companyId)
            ->firstOrFail();
        $row->delete();
    }

    /**
     * Resolve effective codes for a company: overlay wins when present and active.
     *
     * @return array{sku: string, barcode: ?string, name: ?string, source: string}
     */
    public function resolveEffective(string $variantId, ?string $companyId): array
    {
        $variant = ProductVariant::where('product_variant_id', $variantId)->firstOrFail();
        $base = [
            'sku' => (string) $variant->sku,
            'barcode' => $variant->barcode,
            'name' => $variant->name_override,
            'source' => 'tenant',
        ];

        if (! $companyId || ! Schema::hasTable('product_variant_company_overlays')) {
            return $base;
        }

        $overlay = ProductVariantCompanyOverlay::query()
            ->where('product_variant_id', $variantId)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        if (! $overlay) {
            return $base;
        }

        return [
            'sku' => $overlay->local_sku ?: $base['sku'],
            'barcode' => $overlay->local_barcode !== null && $overlay->local_barcode !== ''
                ? $overlay->local_barcode
                : $base['barcode'],
            'name' => $overlay->local_name !== null && $overlay->local_name !== ''
                ? $overlay->local_name
                : $base['name'],
            'source' => 'company_overlay',
        ];
    }
}
