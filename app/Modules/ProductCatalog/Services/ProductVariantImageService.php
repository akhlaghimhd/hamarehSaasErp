<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\ProductCatalog\Models\ProductVariantImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductVariantImageService
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const ALLOWED_MIME = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    private const MIME_TO_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public function listForVariant(string $variantId)
    {
        ProductVariant::where('product_variant_id', $variantId)->firstOrFail();

        return ProductVariantImage::query()
            ->where('product_variant_id', $variantId)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get();
    }

    public function upload(string $variantId, UploadedFile $file): ProductVariantImage
    {
        ProductVariant::where('product_variant_id', $variantId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();

        $mime = $file->getMimeType() ?: '';
        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            throw new \InvalidArgumentException('فرمت تصویر مجاز نیست. jpeg، png، webp یا gif.');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new \InvalidArgumentException('حجم تصویر حداکثر ۵ مگابایت است.');
        }

        // Extension from detected MIME only — never from client original name (blocks .php polyglot).
        $ext = self::MIME_TO_EXT[$mime] ?? 'bin';
        $dir = "product-catalog/{$tenantId}/variants/{$variantId}";
        $name = (string) Str::uuid().'.'.$ext;
        $path = $file->storeAs($dir, $name, 'public');

        return DB::transaction(function () use ($tenantId, $variantId, $path, $file, $mime) {
            $count = ProductVariantImage::where('product_variant_id', $variantId)->count();
            $isPrimary = $count === 0;

            $image = ProductVariantImage::create([
                'product_variant_image_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_variant_id' => $variantId,
                'storage_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $mime,
                'size_bytes' => (int) $file->getSize(),
                'sort_order' => $count,
                'is_primary' => $isPrimary,
                'row_version' => 1,
            ]);

            if ($isPrimary) {
                $this->syncVariantPrimaryUrl($variantId, $image);
            }

            return $image;
        });
    }

    public function setPrimary(string $imageId): ProductVariantImage
    {
        $image = ProductVariantImage::where('product_variant_image_id', $imageId)->firstOrFail();

        return DB::transaction(function () use ($image) {
            ProductVariantImage::where('product_variant_id', $image->product_variant_id)
                ->where('is_primary', true)
                ->get()
                ->each(function (ProductVariantImage $row) {
                    $row->update([
                        'is_primary' => false,
                        'row_version' => ((int) ($row->row_version ?? 1)) + 1,
                    ]);
                });

            $image->update([
                'is_primary' => true,
                'row_version' => ((int) ($image->row_version ?? 1)) + 1,
            ]);

            $fresh = $image->fresh();
            $this->syncVariantPrimaryUrl($image->product_variant_id, $fresh);

            return $fresh;
        });
    }

    public function delete(string $imageId): void
    {
        $image = ProductVariantImage::where('product_variant_image_id', $imageId)->firstOrFail();
        $variantId = $image->product_variant_id;
        $wasPrimary = $image->is_primary;

        DB::transaction(function () use ($image, $variantId, $wasPrimary) {
            $image->update(['row_version' => ((int) ($image->row_version ?? 1)) + 1]);
            $image->delete();

            if ($wasPrimary) {
                $next = ProductVariantImage::where('product_variant_id', $variantId)
                    ->orderBy('sort_order')
                    ->orderBy('created_at')
                    ->first();
                if ($next) {
                    $next->update([
                        'is_primary' => true,
                        'row_version' => ((int) ($next->row_version ?? 1)) + 1,
                    ]);
                    $this->syncVariantPrimaryUrl($variantId, $next);
                } else {
                    $variant = ProductVariant::where('product_variant_id', $variantId)->first();
                    if ($variant) {
                        $variant->update([
                            'image_url' => null,
                            'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
                        ]);
                    }
                }
            }
        });
    }

    private function syncVariantPrimaryUrl(string $variantId, ?ProductVariantImage $image): void
    {
        if (! $image) {
            return;
        }
        // Store path-relative URL via disk helper; domain/CDN can change without DB rewrite.
        $url = Storage::disk('public')->url($image->storage_path);
        $variant = ProductVariant::where('product_variant_id', $variantId)->first();
        if ($variant) {
            $variant->update([
                'image_url' => $url,
                'row_version' => ((int) ($variant->row_version ?? 1)) + 1,
            ]);
        }
    }
}
