<?php

namespace App\Modules\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PostMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'uuid'],
            'movement_type' => ['required', 'integer', 'in:1,2,3,4'],
            'movement_number' => ['nullable', 'string', 'max:50'],
            'source_document_type' => ['nullable', 'string', 'max:50'],
            'source_document_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_variant_id' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'numeric', 'not_in:0'],
            'lines.*.from_warehouse_id' => ['nullable', 'uuid'],
            'lines.*.from_location_id' => ['nullable', 'uuid'],
            'lines.*.to_warehouse_id' => ['nullable', 'uuid'],
            'lines.*.to_location_id' => ['nullable', 'uuid'],
            'lines.*.batch_id' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'company_id.required' => 'شناسه شرکت الزامی است.',
            'movement_type.required' => 'نوع حرکت الزامی است.',
            'lines.required' => 'سطرهای حرکت الزامی است.',
            'lines.*.product_variant_id.required' => 'Variant محصول در هر سطر الزامی است.',
            'lines.*.qty.required' => 'مقدار در هر سطر الزامی است.',
        ];
    }
}
