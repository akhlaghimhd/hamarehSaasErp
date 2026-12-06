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
 * Bundle composition (PC-DEBT-A03 lite).
 * Parent must be is_bundle; components are sellable variants of other templates.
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
     *   name: ?string
     * }>
     */
    public function listComponents(string $parentTemplateId): array
    {
        if (! self::tableReady()) {
            return [];
        }

        ProductTemplate::where('product_template_id', $parentTemplateId)->firstOrFail();

        return ProductBundleComponent::query()
            ->with('componentVariant')
            ->where('parent_template_id', $parentTemplateId)
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get()
            ->map(function (ProductBundleComponent $row) {
                $v = $row->componentVariant;

                return [
                    'product_bundle_component_id' => $row->product_bundle_component_id,
                    'component_variant_id' => $row->component_variant_id,
                    'qty' => (float) $row->qty,
                    'sort_order' => (int) $row->sort_order,
                    'is_optional' => (bool) $row->is_optional,
                    'sku' => $v?->sku,
                    'name' => $v?->name_override,
                ];
            })
            ->all();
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
