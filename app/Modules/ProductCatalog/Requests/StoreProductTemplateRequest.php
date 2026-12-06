<?php

namespace App\Modules\ProductCatalog\Requests;

use App\Modules\ProductCatalog\Services\ProductTaxCategoryCatalog;
use App\Modules\ProductCatalog\Services\ProductUomCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProductTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'product_kind' => ['nullable', 'string', 'max:40', 'in:GOODS,SERVICE,DIGITAL,LICENSE,SUBSCRIPTION,BUNDLE,MANUFACTURED'],
            'product_category_id' => ['nullable', 'uuid'],
            'brand_name' => ['nullable', 'string', 'max:120'],
            'manufacturer_name' => ['nullable', 'string', 'max:120'],
            'mpn' => ['nullable', 'string', 'max:80'],
            'external_ref_system' => ['nullable', 'string', 'max:40'],
            'external_ref_key' => ['nullable', 'string', 'max:120'],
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
            'sales_uom_code' => ['nullable', 'string', 'max:20'],
            'purchase_uom_code' => ['nullable', 'string', 'max:20'],
            'stock_uom_code' => ['nullable', 'string', 'max:20'],
            'tax_category_code' => ['nullable', 'string', 'max:50'],
            'default_fulfillment_profile' => ['nullable', 'integer', 'in:1,2,3,4,5'],
            'subscription_interval_unit' => ['nullable', 'string', 'in:day,week,month,year'],
            'subscription_interval_count' => ['nullable', 'integer', 'min:1'],
            'subscription_trial_days' => ['nullable', 'integer', 'min:0'],
            'license_class' => ['nullable', 'string', 'in:perpetual,term,seat'],
            'license_term_days' => ['nullable', 'integer', 'min:1'],
            'digital_delivery_channel' => ['nullable', 'string', 'in:download,stream,email,api'],
            'digital_asset_ref' => ['nullable', 'string', 'max:255'],
            'planning_strategy' => ['nullable', 'integer', 'in:1,2'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
            'safety_stock_qty' => ['nullable', 'numeric', 'min:0'],
            'reorder_point_qty' => ['nullable', 'numeric', 'min:0'],
            'create_default_variant' => ['nullable', 'boolean'],
            'default_sku' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            foreach (['base_uom_code', 'sales_uom_code', 'purchase_uom_code', 'stock_uom_code'] as $field) {
                $code = $this->input($field);
                if ($code !== null && $code !== '' && ! ProductUomCatalog::isValid($code)) {
                    $v->errors()->add($field, 'واحد اندازه‌گیری نامعتبر است.');
                }
            }
            $tax = $this->input('tax_category_code');
            if ($tax !== null && $tax !== '' && ! ProductTaxCategoryCatalog::isValid($tax)) {
                $v->errors()->add('tax_category_code', 'دسته مالیاتی نامعتبر است.');
            }
        });
    }
}
