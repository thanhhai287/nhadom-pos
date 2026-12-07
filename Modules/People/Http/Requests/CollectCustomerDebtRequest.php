<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CollectCustomerDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('collect_customer_debt');
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => [
                'nullable',
                'string',
                Rule::in(['Cash', 'Bank Transfer', 'Card', 'E-Wallet', 'cash', 'bank_transfer', 'card', 'ewallet']),
            ],
            'cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'paid_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Vui lòng nhập số tiền thu nợ.',
            'amount.min' => 'Số tiền thu nợ phải lớn hơn 0.',
            'payment_method.in' => 'Phương thức thu nợ không hợp lệ.',
            'cash_account_id.exists' => 'Quỹ nhận tiền không tồn tại.',
        ];
    }
}
