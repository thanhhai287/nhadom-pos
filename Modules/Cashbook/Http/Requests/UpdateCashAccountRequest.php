<?php

namespace Modules\Cashbook\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Cashbook\Entities\CashAccount;

class UpdateCashAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_cash_accounts');
    }

    public function rules(): array
    {
        $accountId = $this->route('account') instanceof CashAccount
            ? $this->route('account')->id
            : (int) $this->route('account');

        return [
            'code' => [
                'required',
                'string',
                'max:64',
                'alpha_dash',
                Rule::unique('cash_accounts', 'code')->ignore($accountId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in([
                CashAccount::TYPE_CASH,
                CashAccount::TYPE_BANK,
                CashAccount::TYPE_EWALLET,
            ])],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'bank_bin' => ['nullable', 'string', 'max:32'],
            'account_number' => ['nullable', 'string', 'max:64'],
            'account_holder' => ['nullable', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã quỹ / tài khoản.',
            'code.unique' => 'Mã quỹ / tài khoản này đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên quỹ / tài khoản.',
            'type.required' => 'Vui lòng chọn phân loại quỹ.',
            'opening_balance.min' => 'Số dư đầu kỳ không được nhỏ hơn 0.',
        ];
    }
}
