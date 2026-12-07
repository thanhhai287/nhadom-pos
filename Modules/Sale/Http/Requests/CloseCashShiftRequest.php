<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CloseCashShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['manage_cash_shifts', 'create_pos_sales', 'view_all_cash_shifts']);
    }

    public function rules(): array
    {
        return [
            'counted_cash' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'counted_cash.required' => 'Vui lòng nhập số tiền mặt đếm thực tế cuối ca.',
            'counted_cash.integer' => 'Tiền mặt đếm thực tế phải là số nguyên đồng.',
            'counted_cash.min' => 'Tiền mặt đếm thực tế không được nhỏ hơn 0.',
        ];
    }
}
