<?php

namespace Modules\Adjustment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AddStocktakeItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['create_stocktakes', 'approve_stocktakes']);
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', 'string', Rule::in(['product', 'category', 'all'])],
            'product_id' => ['nullable', 'required_if:mode,product', 'integer', 'exists:products,id'],
            'variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'counted_quantity' => ['nullable', 'integer', 'min:0'],
            'category_id' => ['nullable', 'required_if:mode,category', 'integer', 'exists:categories,id'],
            'default_counted_mode' => ['nullable', 'string', Rule::in(['system', 'zero'])],
        ];
    }

    public function messages(): array
    {
        return [
            'mode.required' => 'Vui lòng chọn phương thức thêm hàng vào phiếu kiểm kho.',
            'product_id.required_if' => 'Vui lòng chọn sản phẩm cần thêm.',
            'product_id.exists' => 'Sản phẩm đã chọn không tồn tại.',
            'category_id.required_if' => 'Vui lòng chọn danh mục cần thêm.',
            'category_id.exists' => 'Danh mục đã chọn không tồn tại.',
        ];
    }
}
