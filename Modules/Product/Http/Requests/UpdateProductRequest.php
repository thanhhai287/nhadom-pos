<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateProductRequest extends FormRequest
{
    public function rules()
    {
        return [
            'product_name' => ['required', 'string', 'max:255'],
            'product_code' => ['nullable', 'string', 'max:255', 'unique:products,product_code,' . $this->product->id],
            'product_barcode' => ['nullable', 'string', 'max:255'],
            'product_barcode_symbology' => ['nullable', 'string', 'max:255'],
            'product_unit' => ['nullable', 'string', 'max:255'],
            'product_quantity' => ['nullable', 'integer', 'min:0'],
            'product_cost' => Gate::allows('view_cost_and_profit')
                ? ['required', 'numeric', 'min:0']
                : ['nullable', 'numeric', 'min:0'],
            'product_price' => ['required', 'numeric', 'min:0'],
            'product_stock_alert' => ['nullable', 'integer', 'min:0'],
            'product_order_tax' => ['nullable', 'integer', 'min:0', 'max:100'],
            'product_tax_type' => ['nullable', 'integer'],
            'product_note' => ['nullable', 'string', 'max:1000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'tax_industry_group_id' => ['nullable', 'integer', 'exists:tax_industry_groups,id'],
            'is_online' => ['nullable', 'boolean'],
            'product_is_discount' => ['nullable', 'integer', 'in:0,1'],
            'product_discount_percentage' => ['nullable', 'integer', 'min:0', 'max:100'],
            'product_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'units' => ['nullable', 'array', 'max:30'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.is_base' => ['nullable', 'boolean'],
            'units.*.unit_name' => ['required', 'string', 'max:100'],
            'units.*.ratio' => ['required', 'integer', 'min:1'],
            'units.*.price' => ['required', 'numeric', 'min:0'],
            'units.*.barcode' => ['nullable', 'string', 'max:255'],
            'units.*.is_default_sale' => ['nullable', 'boolean'],
            'units.*.is_default_purchase' => ['nullable', 'boolean'],
            'has_variants' => ['nullable', 'boolean'],
            'auto_generate_variants' => ['nullable', 'boolean'],
            'variant_attributes' => ['nullable', 'array', 'max:10'],
            'variant_attributes.*.name' => ['nullable', 'string', 'max:100'],
            'variant_attributes.*.values' => ['nullable'],
            'variants' => ['nullable', 'array', 'max:200'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.sku' => ['required', 'string', 'max:255'],
            'variants.*.barcode' => ['nullable', 'string', 'max:255'],
            'variants.*.variant_label' => ['required', 'string', 'max:255'],
            'variants.*.attributes' => ['nullable'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.cost' => Gate::allows('view_cost_and_profit')
                ? ['required', 'numeric', 'min:0']
                : ['nullable', 'numeric', 'min:0'],
            'variants.*.quantity' => ['nullable', 'integer', 'min:0'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $productId = $this->product ? (int) $this->product->id : null;
            StoreProductRequest::validateProductUnitsAndVariants($validator, $this->all(), $productId);
        });
    }

    public function authorize()
    {
        return Gate::allows('edit_products');
    }
}
