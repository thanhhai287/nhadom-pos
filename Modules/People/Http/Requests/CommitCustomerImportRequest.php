<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CommitCustomerImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_customers');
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
            'file.required_without' => 'Vui lòng chọn file Excel khách hàng cần nhập.',
            'duplicate_mode.required' => 'Vui lòng chọn cách xử lý khi gặp số điện thoại trùng (Cập nhật hoặc Bỏ qua).',
            'duplicate_mode.in' => 'Chế độ xử lý số điện thoại trùng không hợp lệ.',
        ];
    }
}
