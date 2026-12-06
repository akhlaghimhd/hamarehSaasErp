<?php

namespace App\Modules\ProductCatalog\Requests;

use App\Modules\ProductCatalog\Services\ProductUomCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $uom = Rule::in(ProductUomCatalog::codes());

        return [
            'sku' => ['required', 'string', 'max:80'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'name_override' => ['nullable', 'string', 'max:200'],
            'is_active' => ['nullable', 'boolean'],
            'is_stockable' => ['nullable', 'boolean'],
            'valuation_method' => ['nullable', 'integer', 'in:1,2,3,4'],
            'requires_batch' => ['nullable', 'boolean'],
            'requires_serial' => ['nullable', 'boolean'],
            'requires_expiry' => ['nullable', 'boolean'],
            'shelf_life_days' => ['nullable', 'integer', 'min:1'],
            'weight_net' => ['nullable', 'numeric'],
            'weight_gross' => ['nullable', 'numeric'],
            'weight_uom_code' => ['nullable', 'string', 'max:20'],
            'length_val' => ['nullable', 'numeric', 'min:0'],
            'width_val' => ['nullable', 'numeric', 'min:0'],
            'height_val' => ['nullable', 'numeric', 'min:0'],
            'dimension_uom_code' => ['nullable', 'string', 'max:20'],
            'min_order_qty' => ['nullable', 'numeric', 'min:0'],
            'order_multiple' => ['nullable', 'numeric', 'min:0'],
            'units_per_inner' => ['nullable', 'numeric', 'min:0.0001'],
            'inners_per_outer' => ['nullable', 'numeric', 'min:0.0001'],
            'outers_per_pallet' => ['nullable', 'numeric', 'min:0.0001'],
            'inner_uom_code' => ['nullable', 'string', 'max:20', $uom],
            'outer_uom_code' => ['nullable', 'string', 'max:20', $uom],
            'pallet_uom_code' => ['nullable', 'string', 'max:20', $uom],
            'notes' => ['nullable', 'string', 'max:2000'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'attribute_values' => ['nullable', 'array'],
            'attribute_values.*.product_attribute_id' => ['required_with:attribute_values', 'uuid'],
            'attribute_values.*.product_attribute_value_id' => ['required_with:attribute_values', 'uuid'],
        ];
    }
}
