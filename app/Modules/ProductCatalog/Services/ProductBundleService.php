<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductBundleComponent;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Bundle composition (PC-DEBT-A03).
 * Parent must be is_bundle; components are variants of other templates.
 * expand() produces fulfillment lines for OrderManagement consumers.
 */
class ProductBundleService
{
    public static function tableReady(): bool
    {
        return Schema::hasTable('product_bundle_components');
    }

    /**
     * @return list<array{
     *   product_bundle_component_id: string,
     *   component_variant_id: string,
     *   qty: float,
     *   sort_order: int,
     *   is_optional: bool,
     *   sku: ?string,
     *   name: ?string,
     *   component_template_id: ?string,
     *   default_fulfillment_profile: ?int,
     *   is_license: bool,
     *   is_digital: bool,
     *   is_stockable: bool
     * }>
     */
    public function listComponents(string $parentTemplateId): array
    {
        if (! self::tableReady()) {
            return [];
        }

        ProductTemplate::where('product_template_id', $parentTemplateId)->firstOrFail();

        return ProductBundleComponent::query()
            ->with(['componentVariant.template'])
            ->where('parent_template_id', $parentTemplateId)
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get()
            ->map(function (ProductBundleComponent $row) {
                $v = $row->componentVariant;
                $t = $v?->template;

                return [
                    'product_bundle_component_id' => $row->product_bundle_component_id,
                    'component_variant_id' => $row->component_variant_id,
                    'qty' => (float) $row->qty,
                    'sort_order' => (int) $row->sort_order,
                    'is_optional' => (bool) $row->is_optional,
                    'sku' => $v?->sku,
                    'name' => $v?->name_override,
                    'component_template_id' => $v?->product_template_id,
                    'default_fulfillment_profile' => $t?->default_fulfillment_profile !== null
                        ? (int) $t->default_fulfillment_profile
                        : null,
                    'is_license' => (bool) ($t?->is_license ?? false),
                    'is_digital' => (bool) ($t?->is_digital ?? false),
                    'is_stockable' => (bool) ($v?->is_stockable ?? $t?->is_stockable ?? true),
                ];
            })
            ->all();
    }

    /**
     * Expand a parent quantity into independent fulfillment lines (catalog contract).
     * Optional components are included only when $includeOptional is true.
     *
     * @return list<array{
     *   component_variant_id: string,
     *   parent_template_id: string,
     *   qty: float,
     *   is_optional: bool,
     *   sku: ?string,
     *   name: ?string,
     *   fulfillment_profile: ?int,
     *   is_license: bool,
     *   is_digital: bool,
     *   is_stockable: bool
     * }>
     */
    public function expand(string $parentTemplateId, float $parentQty = 1.0, bool $includeOptional = true): array
    {
        if ($parentQty <= 0) {
            throw new \InvalidArgumentException('تعداد والد باید بزرگ‌تر از صفر باشد.');
        }

        $parent = ProductTemplate::where('product_template_id', $parentTemplateId)->firstOrFail();
        if (! (bool) ($parent->is_bundle ?? false)) {
            throw new \InvalidArgumentException('فقط قالب باندل قابل گسترش است.');
        }

        $lines = [];
        foreach ($this->listComponents($parentTemplateId) as $c) {
            if ($c['is_optional'] && ! $includeOptional) {
                continue;
            }
            $lines[] = [
                'component_variant_id' => $c['component_variant_id'],
                'parent_template_id' => $parentTemplateId,
                'qty' => round((float) $c['qty'] * $parentQty, 6),
                'is_optional' => $c['is_optional'],
                'sku' => $c['sku'],
                'name' => $c['name'],
                'fulfillment_profile' => $c['default_fulfillment_profile'],
                'is_license' => $c['is_license'],
                'is_digital' => $c['is_digital'],
                'is_stockable' => $c['is_stockable'],
            ];
        }

        return $lines;
    }

    /**
     * Replace full component list for a bundle template.
     *
     * @param  list<array{component_variant_id: string, qty?: float|int, sort_order?: int, is_optional?: bool}>  $rows
     */
    public function syncComponents(string $parentTemplateId, array $rows): array
    {
        if (! self::tableReady()) {
            throw new \InvalidArgumentException('جدول اجزای باندل در دسترس نیست.');
        }

        $parent = ProductTemplate::where('product_template_id', $parentTemplateId)->firstOrFail();
        if (! (bool) ($parent->is_bundle ?? false)) {
            throw new \InvalidArgumentException('فقط قالب‌های باندل می‌توانند اجزا داشته باشند.');
        }

        $tenantId = TenantContext::getInstance()->getTenantId() ?? $parent->tenant_id;
        $actor = Auth::id() !== null ? (string) Auth::id() : null;

        $normalized = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $vid = isset($row['component_variant_id']) ? (string) $row['component_variant_id'] : '';
            if ($vid === '' || isset($seen[$vid])) {
                continue;
            }
            $variant = ProductVariant::where('product_variant_id', $vid)->firstOrFail();
            if ((string) $variant->product_template_id === (string) $parentTemplateId) {
                throw new \InvalidArgumentException('نمی‌توان یک variant از خود باندل را به‌عنوان جزء ثبت کرد.');
            }
            $qty = isset($row['qty']) ? (float) $row['qty'] : 1.0;
            if ($qty <= 0) {
                throw new \InvalidArgumentException('تعداد جزء باید بزرگ‌تر از صفر باشد.');
            }
            $seen[$vid] = true;
            $normalized[] = [
                'component_variant_id' => $vid,
                'qty' => $qty,
                'sort_order' => isset($row['sort_order']) ? (int) $row['sort_order'] : $i,
                'is_optional' => (bool) ($row['is_optional'] ?? false),
            ];
        }

        ProductBundleComponent::query()
            ->where('parent_template_id', $parentTemplateId)
            ->get()
            ->each(function (ProductBundleComponent $row) use ($actor) {
                $row->update([
                    'deleted_by' => $actor,
                    'row_version' => ((int) ($row->row_version ?? 1)) + 1,
                ]);
                $row->delete();
            });

        foreach ($normalized as $row) {
            ProductBundleComponent::create([
                'product_bundle_component_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'parent_template_id' => $parentTemplateId,
                'component_variant_id' => $row['component_variant_id'],
                'qty' => $row['qty'],
                'sort_order' => $row['sort_order'],
                'is_optional' => $row['is_optional'],
                'created_by' => $actor,
                'row_version' => 1,
            ]);
        }

        return $this->listComponents($parentTemplateId);
    }
}
