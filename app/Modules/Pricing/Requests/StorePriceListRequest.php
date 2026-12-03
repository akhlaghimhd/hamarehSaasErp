<?php

namespace App\Modules\Pricing\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePriceListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'currency_code' => ['required', 'string', 'max:10'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date'],
            'is_default' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'company_id.required' => 'شناسه شرکت الزامی است.',
            'code.required' => 'کد لیست قیمت الزامی است.',
            'name.required' => 'نام لیست قیمت الزامی است.',
            'currency_code.required' => 'کد ارز الزامی است.',
        ];
    }
}
