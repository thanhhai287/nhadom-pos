<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CommitProductImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_products');
    }

    public function rules(): array
    {
        return [
            'preview_token' => ['nullable', 'required_without:file', 'string'],
            'file' => ['nullable', 'required_without:preview_token', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'duplicate_mode' => ['required', 'string', Rule::in(['skip', 'update'])],
        ];
    }

    public function messages(): array
    {
        return [
            'preview_token.required_without' => 'Thiếu mã phiên xem trước hoặc file Excel.',
            'file.required_without' => 'Vui lòng chọn file Excel cần nhập.',
            'duplicate_mode.required' => 'Vui lòng chọn cách xử lý khi gặp mã sản phẩm trùng (Cập nhật hoặc Bỏ qua).',
            'duplicate_mode.in' => 'Chế độ xử lý mã trùng không hợp lệ.',
        ];
    }
}
