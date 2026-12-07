<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PaySupplierDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('pay_supplier_debt');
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
            'amount.required' => 'Vui lòng nhập số tiền trả nợ nhà cung cấp.',
            'amount.min' => 'Số tiền trả nợ phải lớn hơn 0.',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ.',
            'cash_account_id.exists' => 'Quỹ chi tiền không tồn tại.',
        ];
    }
}
