<?php

namespace App\Modules\Pricing\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResolvePriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'uuid'],
            'product_variant_id' => ['required', 'uuid'],
            'qty' => ['nullable', 'numeric', 'gt:0'],
            'price_list_id' => ['nullable', 'uuid'],
            'uom_code' => ['nullable', 'string', 'max:20'],
        ];
    }
}
