<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Setting\Support\VietQrBankCatalog;

class UpdateVietQrSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_settings');
    }

    public function rules(): array
    {
        return [
            'vietqr_enabled' => ['nullable', 'boolean'],
            'bank_bin' => ['nullable', 'string', Rule::in(VietQrBankCatalog::bins())],
            'bank_account_no' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9\s\-]*$/'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'vietqr_template' => ['nullable', 'string', Rule::in(['compact2', 'compact', 'qr_only', 'print'])],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_bin.in' => 'Ngân hàng nhận tiền không hợp lệ.',
            'bank_account_no.regex' => 'Số tài khoản chỉ được chứa chữ cái và chữ số.',
            'vietqr_template.in' => 'Mẫu hiển thị VietQR không hợp lệ.',
        ];
    }
}
