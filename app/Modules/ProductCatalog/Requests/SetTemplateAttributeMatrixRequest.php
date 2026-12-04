<?php

namespace App\Modules\ProductCatalog\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SetTemplateAttributeMatrixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'attributes' => ['required', 'array', 'min:1'],
            'attributes.*.product_attribute_id' => ['required', 'uuid'],
            'attributes.*.value_ids' => ['required', 'array', 'min:1'],
            'attributes.*.value_ids.*' => ['uuid'],
        ];
    }
}
