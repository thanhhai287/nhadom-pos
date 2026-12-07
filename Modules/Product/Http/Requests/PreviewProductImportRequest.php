<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class PreviewProductImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_products');
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Vui lòng chọn file Excel (.xlsx) cần tải lên.',
            'file.mimes' => 'Định dạng file không hợp lệ (chỉ hỗ trợ .xlsx, .xls hoặc .csv).',
            'file.max' => 'Dung lượng file không được vượt quá 10MB.',
        ];
    }
}
