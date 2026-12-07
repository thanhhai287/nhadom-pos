<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateReceiptSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_settings');
    }

    public function rules(): array
    {
        return [
            'receipt_paper_size' => ['required', 'string', Rule::in(['k57', 'k80', 'a4'])],
            'receipt_show_logo' => ['nullable', 'boolean'],
            'receipt_show_address' => ['nullable', 'boolean'],
            'receipt_show_phone' => ['nullable', 'boolean'],
            'receipt_show_qr' => ['nullable', 'boolean'],
            'receipt_auto_print' => ['nullable', 'boolean'],
            'receipt_thank_you_message' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'receipt_paper_size.in' => 'Khổ giấy in hóa đơn không hợp lệ (chỉ hỗ trợ K57, K80 hoặc A4).',
        ];
    }
}
