<?php

namespace Modules\Cashbook\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreCashTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_cash_vouchers');
    }

    public function rules(): array
    {
        return [
            'from_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'to_account_id' => ['required', 'integer', 'exists:cash_accounts,id', 'different:from_account_id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'voucher_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'from_account_id.required' => 'Vui lòng chọn quỹ chuyển đi.',
            'to_account_id.required' => 'Vui lòng chọn quỹ nhận tiền.',
            'to_account_id.different' => 'Quỹ nguồn và quỹ đích không được trùng nhau.',
            'amount.required' => 'Vui lòng nhập số tiền cần chuyển.',
            'amount.min' => 'Số tiền chuyển quỹ phải lớn hơn 0.',
        ];
    }
}
