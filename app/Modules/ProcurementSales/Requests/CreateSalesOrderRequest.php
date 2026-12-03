<?php

namespace App\Modules\ProcurementSales\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CreateSalesOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company_id' => ['nullable', 'uuid'],
            'customer_id' => ['required', 'uuid'],
            'currency_id' => ['required', 'uuid'],
            'order_date' => ['required', 'date'],
            'delivery_date' => ['nullable', 'date'],
            'warehouse_id' => ['nullable', 'uuid'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['nullable', 'uuid'],
            'items.*.product_variant_id' => ['nullable', 'uuid'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'gte:0'],
            'items.*.tax_amount' => ['nullable', 'numeric', 'gte:0'],
            'items.*.uom_code' => ['nullable', 'string', 'max:30'],
            'items.*.line_number' => ['nullable', 'integer', 'min:1'],
            'items.*.description' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $items = $this->input('items', []);
            foreach ($items as $i => $item) {
                $hasVariant = ! empty($item['product_variant_id']);
                $hasItem = ! empty($item['item_id']);
                if (! $hasVariant && ! $hasItem) {
                    $v->errors()->add(
                        "items.$i.product_variant_id",
                        'هر سطر باید product_variant_id یا item_id داشته باشد.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'مشتری الزامی است.',
            'currency_id.required' => 'ارز الزامی است.',
            'order_date.required' => 'تاریخ سفارش الزامی است.',
            'items.required' => 'حداقل یک سطر سفارش الزامی است.',
        ];
    }
}
