<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\ProductCatalog\Models\ProductVariantAttributeValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProductAttributeServiceBodyB
{
    /**
     * @param  array<string, mixed>  $options
     * @return array{created: int, skipped: int, variants: list<array<string, mixed>>}
     */
    public function generateVariants(string $templateId, array $options = []): array
    {
        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();
        if (! $tenantId) {
            throw new \InvalidArgumentException('بافت tenant برای تولید واحد فروش تنظیم نشده است.');
        }

        $genOpts = ProductAttributeGenerateOptions::normalize($options);
        $maxCombos = $genOpts['max_combos'];
        $offset = $genOpts['offset'];
        $limit = $genOpts['limit'];

        $matrix = $this->getTemplateMatrix($templateId);
        $dims = [];
        foreach ($matrix as $line) {
            if (($line['usage_kind'] ?? null) === 'spec') {
                continue;
            }
            if (array_key_exists('is_variant', $line) && ! (bool) $line['is_variant']) {
                continue;
            }
            $selected = array_values(array_filter($line['values'] ?? [], fn ($v) => ! empty($v['selected'])));
            if (count($selected) === 0) {
                continue;
            }
            $dims[] = [
                'attribute_id' => $line['product_attribute_id'],
                'values' => $selected,
            ];
        }
        if (count($dims) === 0) {
            throw new \InvalidArgumentException(
                'برای تولید خودکار واحد فروش، در ماتریس ویژگی حداقل یک ویژگی variant با مقدار انتخاب‌شده لازم است. '
                .'یا از «ثبت دستی» در تب واحدهای فروش استفاده کنید.'
            );
        }

        $combos = [[]];
        foreach ($dims as $dim) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($dim['values'] as $val) {
                    $next[] = array_merge($combo, [[
                        'product_attribute_id' => $dim['attribute_id'],
                        'product_attribute_value_id' => $val['product_attribute_value_id'],
                        'code' => $val['code'],
                        'name' => $val['name'],
                    ]]);
                }
            }
            $combos = $next;
            if (count($combos) > $maxCombos) {
                throw new \InvalidArgumentException(
                    'تعداد ترکیب‌های ماتریس بیش از '.$maxCombos.' است و قابل تولید یکجا نیست. '
                    .'مقادیر انتخاب‌شده را کاهش دهید، limit/offset بدهید، یا واحدها را دستی بسازید.'
                );
            }
        }

        if ($offset > 0 || $limit !== null) {
            $slice = $limit !== null ? array_slice($combos, $offset, $limit) : array_slice($combos, $offset);
            $combos = array_values($slice);
        }

        $barcodeFromSku = (bool) ($options['barcode_from_sku'] ?? false);
        $minOrder = array_key_exists('min_order_qty', $options) && $options['min_order_qty'] !== null
            ? (float) $options['min_order_qty'] : null;
        $orderMultiple = array_key_exists('order_multiple', $options) && $options['order_multiple'] !== null
            ? (float) $options['order_multiple'] : null;
        $weightNet = array_key_exists('weight_net', $options) && $options['weight_net'] !== null
            ? (float) $options['weight_net'] : null;
        $weightGross = array_key_exists('weight_gross', $options) && $options['weight_gross'] !== null
            ? (float) $options['weight_gross'] : null;
        $weightUom = isset($options['weight_uom_code']) && $options['weight_uom_code'] !== null && $options['weight_uom_code'] !== ''
            ? strtoupper(substr((string) $options['weight_uom_code'], 0, 16))
            : null;

        return DB::transaction(function () use (
            $template,
            $tenantId,
            $combos,
            $templateId,
            $barcodeFromSku,
            $minOrder,
            $orderMultiple,
            $weightNet,
            $weightGross,
            $weightUom
        ) {
            $created = 0;
            $skipped = 0;
            $out = [];
            foreach ($combos as $combo) {
                $codes = array_map(fn ($v) => preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $v['code']) ?: 'X', $combo);
                $names = array_map(fn ($v) => $v['name'], $combo);
                $baseSku = substr(($template->code ?: 'SKU').'-'.implode('-', $codes), 0, 64);
                $sku = $baseSku;

                $comboLines = array_map(static fn ($v) => [
                    'product_attribute_id' => $v['product_attribute_id'],
                    'product_attribute_value_id' => $v['product_attribute_value_id'],
                ], $combo);
                if (AttributeCombinationPolicy::existsOnTemplate($templateId, $comboLines)) {
                    $skipped++;
                    continue;
                }

                $valueIds = AttributeCombinationPolicy::normalizeValueIds($comboLines);
                if (ComboExclusionPolicy::isExcluded($templateId, $valueIds)) {
                    $skipped++;
                    continue;
                }

                if (ProductVariant::withTrashed()->where('sku', $sku)->exists()) {
                    $sku = substr($baseSku, 0, 56).'-'.Str::lower(Str::random(6));
                }

                $variantPayload = [
                    'product_variant_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'sku' => $sku,
                    'barcode' => $barcodeFromSku ? $sku : null,
                    'name_override' => mb_substr(implode(' / ', $names), 0, 200),
                    'is_active' => true,
                    'is_stockable' => (bool) ($template->is_stockable ?? true),
                    'requires_batch' => false,
                    'requires_serial' => false,
                    'row_version' => 1,
                ];
                if ($minOrder !== null) {
                    $variantPayload['min_order_qty'] = $minOrder;
                }
                if ($orderMultiple !== null) {
                    $variantPayload['order_multiple'] = $orderMultiple;
                }
                if ($weightNet !== null) {
                    $variantPayload['weight_net'] = $weightNet;
                }
                if ($weightGross !== null) {
                    $variantPayload['weight_gross'] = $weightGross;
                }
                if ($weightUom !== null) {
                    $variantPayload['weight_uom_code'] = $weightUom;
                }

                $variant = ProductVariant::create($variantPayload);

                foreach ($combo as $val) {
                    ProductVariantAttributeValue::create([
                        'product_variant_attribute_value_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_variant_id' => $variant->product_variant_id,
                        'product_attribute_id' => $val['product_attribute_id'],
                        'product_attribute_value_id' => $val['product_attribute_value_id'],
                        'row_version' => 1,
                    ]);
                }
                $created++;
                $out[] = [
                    'product_variant_id' => $variant->product_variant_id,
                    'sku' => $variant->sku,
                    'barcode' => $variant->barcode,
                    'name_override' => $variant->name_override,
                    'is_active' => $variant->is_active,
                    'min_order_qty' => $variant->min_order_qty ?? null,
                    'weight_net' => $variant->weight_net ?? null,
                ];
            }

            return [
                'created' => $created,
                'skipped' => $skipped,
                'variants' => $out,
            ];
        });
    }
}
