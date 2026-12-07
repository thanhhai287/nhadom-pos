<?php

namespace Modules\Adjustment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreStocktakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_stocktakes');
    }

    public function rules(): array
    {
        return [
            'scope' => ['required', 'string', Rule::in(['empty', 'category', 'all'])],
            'category_id' => ['nullable', 'required_if:scope,category', 'integer', 'exists:categories,id'],
            'default_counted_mode' => ['nullable', 'string', Rule::in(['system', 'zero'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'scope.required' => 'Vui lòng chọn phạm vi khởi tạo phiếu kiểm kho.',
            'scope.in' => 'Phạm vi khởi tạo phiếu kiểm kho không hợp lệ.',
            'category_id.required_if' => 'Vui lòng chọn danh mục sản phẩm cần kiểm kho.',
            'category_id.exists' => 'Danh mục sản phẩm đã chọn không tồn tại.',
        ];
    }
}
