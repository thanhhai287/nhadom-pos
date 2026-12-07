<?php

namespace Modules\Adjustment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Adjustment\Entities\StockWriteOff;

class StoreStockWriteOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_write_offs');
    }

    public function rules(): array
    {
        return [
            'write_off_date' => ['nullable', 'date'],
            'reason_category' => ['required', 'string', Rule::in(array_keys(StockWriteOff::REASON_LABELS))],
            'reason' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.item_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason_category.required' => 'Vui lòng chọn nhóm lý do xuất hủy.',
            'reason_category.in' => 'Nhóm lý do xuất hủy không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do xuất hủy cụ thể.',
            'items.required' => 'Vui lòng chọn ít nhất một sản phẩm cần xuất hủy.',
            'items.min' => 'Vui lòng chọn ít nhất một sản phẩm cần xuất hủy.',
            'items.*.product_id.required' => 'Vui lòng chọn sản phẩm xuất hủy.',
            'items.*.product_id.exists' => 'Sản phẩm xuất hủy không tồn tại.',
            'items.*.quantity.required' => 'Vui lòng nhập số lượng xuất hủy.',
            'items.*.quantity.min' => 'Số lượng xuất hủy phải từ 1 trở lên.',
        ];
    }
}
