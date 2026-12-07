<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class OpenCashShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['manage_cash_shifts', 'create_pos_sales', 'view_all_cash_shifts']);
    }

    public function rules(): array
    {
        return [
            'opening_cash' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'opening_cash.required' => 'Vui lòng nhập số tiền mặt đầu ca.',
            'opening_cash.integer' => 'Số tiền mặt đầu ca phải là số nguyên đồng.',
            'opening_cash.min' => 'Số tiền mặt đầu ca không được nhỏ hơn 0.',
        ];
    }
}
