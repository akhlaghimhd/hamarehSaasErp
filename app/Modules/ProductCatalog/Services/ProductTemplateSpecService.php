<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductAttribute;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PC-DEBT-B02 — attach informational (spec) attributes to template without creating variants.
 */
class ProductTemplateSpecService
{
    /** @return list<array<string, mixed>> */
    public function listForTemplate(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        if (! Schema::hasTable('product_template_specs')) {
            return [];
        }

        $rows = DB::table('product_template_specs as pts')
            ->leftJoin('product_attributes as pa', 'pa.product_attribute_id', '=', 'pts.product_attribute_id')
            ->leftJoin('product_attribute_values as pav', 'pav.product_attribute_value_id', '=', 'pts.product_attribute_value_id')
            ->where('pts.product_template_id', $templateId)
            ->orderBy('pts.sequence')
            ->get([
                'pts.product_template_spec_id',
                'pts.product_attribute_id',
                'pts.product_attribute_value_id',
                'pts.free_text_value',
                'pts.sequence',
                'pa.code as attribute_code',
                'pa.name as attribute_name',
                'pav.code as value_code',
                'pav.name as value_name',
            ]);

        return $rows->map(fn ($r) => (array) $r)->all();
    }

    /**
     * @param  list<array{product_attribute_id: string, product_attribute_value_id?: string|null, free_text_value?: string|null}>  $lines
     * @return list<array<string, mixed>>
     */
    public function sync(string $templateId, array $lines): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        if (! Schema::hasTable('product_template_specs')) {
            throw new \RuntimeException('جدول مشخصات قالب هنوز migrate نشده است.');
        }
        $tenantId = TenantContext::getInstance()->getTenantId();

        return DB::transaction(function () use ($tenantId, $templateId, $lines) {
            DB::table('product_template_specs')->where('product_template_id', $templateId)->delete();

            $seq = 0;
            foreach ($lines as $line) {
                $attrId = $line['product_attribute_id'] ?? null;
                if (! $attrId) {
                    continue;
                }
                $attr = ProductAttribute::where('product_attribute_id', $attrId)->first();
                if (! $attr) {
                    throw new \InvalidArgumentException('ویژگی مشخصات نامعتبر است.');
                }
                // Prefer spec/non-variant attributes
                $isAxis = method_exists($attr, 'isVariantAxis') ? $attr->isVariantAxis() : (bool) ($attr->is_variant ?? true);
                if ($isAxis && ($attr->usage_kind ?? null) !== 'spec') {
                    // allow but recommend usage_kind=spec; do not hard-fail for migration period
                }

                DB::table('product_template_specs')->insert([
                    'product_template_spec_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'product_attribute_id' => $attrId,
                    'product_attribute_value_id' => $line['product_attribute_value_id'] ?? null,
                    'free_text_value' => $line['free_text_value'] ?? null,
                    'sequence' => $seq++,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $this->listForTemplate($templateId);
        });
    }
}
