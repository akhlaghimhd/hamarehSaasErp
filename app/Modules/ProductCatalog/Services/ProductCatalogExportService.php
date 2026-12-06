<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Master-data export helpers (PC-DEBT-H04 lite).
 * CSV of active templates for the current tenant context.
 */
class ProductCatalogExportService
{
    /**
     * @param  array{q?: string, product_category_id?: string, lifecycle_status?: int|string, is_active?: mixed}  $filters
     */
    public function templatesCsv(array $filters = []): StreamedResponse
    {
        $q = ProductTemplate::query()->with('category')->orderBy('code');

        $term = isset($filters['q']) && is_string($filters['q']) ? trim($filters['q']) : '';
        if ($term !== '') {
            $like = '%'.$term.'%';
            $q->where(function ($qq) use ($like) {
                $qq->where('code', 'ilike', $like)->orWhere('name', 'ilike', $like);
            });
        }

        if (! empty($filters['product_category_id']) && is_string($filters['product_category_id'])) {
            $q->where('product_category_id', $filters['product_category_id']);
        }

        if (array_key_exists('lifecycle_status', $filters)
            && $filters['lifecycle_status'] !== null
            && $filters['lifecycle_status'] !== '') {
            $q->where('lifecycle_status', (int) $filters['lifecycle_status']);
        }

        if (array_key_exists('is_active', $filters)
            && $filters['is_active'] !== null
            && $filters['is_active'] !== '') {
            $raw = $filters['is_active'];
            if (is_bool($raw)) {
                $q->where('is_active', $raw);
            } else {
                $parsed = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $q->where('is_active', $parsed);
                }
            }
        }

        $filename = 'product-templates-'.date('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($q) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for Excel
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'product_template_id',
                'code',
                'name',
                'category_code',
                'category_name',
                'base_uom_code',
                'lifecycle_status',
                'is_active',
                'is_stockable',
                'is_purchasable',
                'is_sellable',
                'is_service',
                'is_digital',
                'is_bundle',
                'is_manufacturable',
                'tax_category_code',
                'default_fulfillment_profile',
                'created_at',
            ]);

            $q->chunk(200, function ($rows) use ($out) {
                foreach ($rows as $t) {
                    fputcsv($out, [
                        $t->product_template_id,
                        $t->code,
                        $t->name,
                        $t->category?->code,
                        $t->category?->name,
                        $t->base_uom_code,
                        $t->lifecycle_status,
                        $t->is_active ? '1' : '0',
                        $t->is_stockable ? '1' : '0',
                        $t->is_purchasable ? '1' : '0',
                        $t->is_sellable ? '1' : '0',
                        ($t->is_service ?? false) ? '1' : '0',
                        ($t->is_digital ?? false) ? '1' : '0',
                        ($t->is_bundle ?? false) ? '1' : '0',
                        ($t->is_manufacturable ?? false) ? '1' : '0',
                        $t->tax_category_code,
                        $t->default_fulfillment_profile,
                        optional($t->created_at)?->toIso8601String(),
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
