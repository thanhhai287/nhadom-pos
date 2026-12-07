<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateLoyaltySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_settings');
    }

    public function rules(): array
    {
        return [
            'loyalty_enabled' => ['nullable', 'boolean'],
            'loyalty_earn_amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'loyalty_point_value' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'loyalty_allow_on_discounted_orders' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'loyalty_earn_amount.required' => 'Vui lòng nhập mức chi tiêu để tích được 1 điểm.',
            'loyalty_earn_amount.integer' => 'Mức chi tiêu tích điểm phải là số nguyên (₫).',
            'loyalty_earn_amount.min' => 'Mức chi tiêu tích điểm phải lớn hơn 0.',
            'loyalty_point_value.required' => 'Vui lòng nhập giá trị quy đổi của 1 điểm khi thanh toán.',
            'loyalty_point_value.integer' => 'Giá trị quy đổi 1 điểm phải là số nguyên (₫).',
            'loyalty_point_value.min' => 'Giá trị quy đổi 1 điểm phải lớn hơn 0.',
        ];
    }
}
