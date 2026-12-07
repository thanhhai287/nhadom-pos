<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCreditLimitSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_settings') || Gate::allows('manage_credit_limits');
    }

    public function rules(): array
    {
        return [
            'default_credit_limit_amount' => ['nullable', 'numeric', 'min:0'],
            'default_credit_limit_days' => ['nullable', 'integer', 'min:0'],
            'default_credit_limit_mode' => ['required', 'string', Rule::in(['block', 'warn'])],
        ];
    }

    public function messages(): array
    {
        return [
            'default_credit_limit_amount.min' => 'Hạn mức nợ mặc định không được nhỏ hơn 0.',
            'default_credit_limit_days.min' => 'Số ngày nợ tối đa không được nhỏ hơn 0.',
            'default_credit_limit_mode.in' => 'Chế độ kiểm soát hạn mức không hợp lệ.',
        ];
    }
}
