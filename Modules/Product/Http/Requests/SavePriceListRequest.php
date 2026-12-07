<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SavePriceListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_price_lists');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'customer_group_id' => ['nullable', 'integer', 'exists:customer_groups,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'exists:product_units,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.min_quantity' => ['required', 'integer', 'min:1'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên bảng giá.',
            'customer_group_id.exists' => 'Nhóm khách hàng đã chọn không tồn tại.',
            'ends_at.after_or_equal' => 'Thời gian kết thúc hiệu lực phải sau hoặc bằng thời gian bắt đầu.',
            'items.required' => 'Vui lòng thêm ít nhất một mặt hàng vào bảng giá.',
            'items.min' => 'Vui lòng thêm ít nhất một mặt hàng vào bảng giá.',
            'items.*.product_id.required' => 'Vui lòng chọn sản phẩm cho dòng bảng giá.',
            'items.*.min_quantity.min' => 'Số lượng tối thiểu phải từ 1 trở lên.',
            'items.*.price.min' => 'Đơn giá bảng giá không được nhỏ hơn 0.',
        ];
    }
}
