<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Product\Services\BarcodeLabelService;

class PrintBarcodeSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('print_barcodes');
    }

    public function rules(): array
    {
        return [
            'columns' => ['required', 'integer', Rule::in(BarcodeLabelService::ALLOWED_COLUMNS)],
            'paper_size' => ['required', 'string', Rule::in(array_keys(BarcodeLabelService::PAPER_SIZES))],
            'autoprint' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'exists:product_units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'columns.in' => 'Mẫu số cột tem không hợp lệ (chỉ hỗ trợ 2 cột hoặc 3 cột).',
            'paper_size.in' => 'Khổ giấy tem không hợp lệ (chỉ hỗ trợ 35x22mm hoặc 50x30mm).',
            'items.required' => 'Vui lòng chọn ít nhất một sản phẩm để in tem mã vạch.',
            'items.min' => 'Vui lòng chọn ít nhất một sản phẩm để in tem mã vạch.',
            'items.*.quantity.min' => 'Số lượng tem mỗi dòng phải từ 1 trở lên.',
            'items.*.quantity.max' => 'Số lượng tem mỗi dòng tối đa là 500 tem.',
        ];
    }
}
