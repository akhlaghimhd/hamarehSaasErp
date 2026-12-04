<?php

namespace App\Modules\ProductCatalog\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sku' => ['sometimes', 'string', 'max:80'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'name_override' => ['nullable', 'string', 'max:200'],
            'is_active' => ['nullable', 'boolean'],
            'is_stockable' => ['nullable', 'boolean'],
            'valuation_method' => ['nullable', 'integer', 'in:1,2,3'],
            'requires_batch' => ['nullable', 'boolean'],
            'requires_serial' => ['nullable', 'boolean'],
            'weight_net' => ['nullable', 'numeric'],
            'weight_gross' => ['nullable', 'numeric'],
            'weight_uom_code' => ['nullable', 'string', 'max:20'],
            'length_val' => ['nullable', 'numeric', 'min:0'],
            'width_val' => ['nullable', 'numeric', 'min:0'],
            'height_val' => ['nullable', 'numeric', 'min:0'],
            'dimension_uom_code' => ['nullable', 'string', 'max:20'],
            'min_order_qty' => ['nullable', 'numeric', 'min:0'],
            'order_multiple' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'attribute_values' => ['nullable', 'array'],
            'attribute_values.*.product_attribute_id' => ['required_with:attribute_values', 'uuid'],
            'attribute_values.*.product_attribute_value_id' => ['required_with:attribute_values', 'uuid'],
        ];
    }
}
