<?php

namespace App\Modules\ProductCatalog\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['sometimes', 'string', 'max:50'],
            'name' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'product_category_id' => ['nullable', 'uuid'],
            'is_stockable' => ['nullable', 'boolean'],
            'is_sellable' => ['nullable', 'boolean'],
            'is_purchasable' => ['nullable', 'boolean'],
            'is_manufacturable' => ['nullable', 'boolean'],
            'is_service' => ['nullable', 'boolean'],
            'is_digital' => ['nullable', 'boolean'],
            'is_license' => ['nullable', 'boolean'],
            'is_subscription' => ['nullable', 'boolean'],
            'is_bundle' => ['nullable', 'boolean'],
            'lifecycle_status' => ['nullable', 'integer', 'in:1,2,3,4'],
            'base_uom_code' => ['nullable', 'string', 'max:20'],
            'tax_category_code' => ['nullable', 'string', 'max:50'],
            'default_fulfillment_profile' => ['nullable', 'integer', 'in:1,2,3,4,5'],
            // Client may send current row_version; mismatch → 409 from service.
            'row_version' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
