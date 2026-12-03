<?php

namespace App\Modules\Pricing\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddPriceListItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_variant_id' => ['required', 'uuid'],
            'uom_code' => ['required', 'string', 'max:20'],
            'min_qty' => ['nullable', 'numeric', 'gt:0'],
            'unit_price' => ['required', 'numeric', 'gte:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_variant_id.required' => 'Variant محصول الزامی است.',
            'uom_code.required' => 'واحد اندازه‌گیری الزامی است.',
            'unit_price.required' => 'قیمت واحد الزامی است.',
        ];
    }
}
