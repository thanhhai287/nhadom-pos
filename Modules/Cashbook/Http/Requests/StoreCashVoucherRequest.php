<?php

namespace Modules\Cashbook\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Cashbook\Entities\CashVoucher;

class StoreCashVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_cash_vouchers');
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in([CashVoucher::KIND_RECEIPT, CashVoucher::KIND_PAYMENT])],
            'type_id' => ['required', 'integer', 'exists:cash_voucher_types,id'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'voucher_date' => ['nullable', 'date'],
            'counterparty_kind' => ['nullable', 'string', Rule::in(['customer', 'supplier', 'none'])],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'affects_pnl' => ['nullable', 'boolean'],
            'attach_open_shift' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'kind.required' => 'Vui lòng chọn loại phiếu thu hoặc chi.',
            'kind.in' => 'Loại phiếu không hợp lệ.',
            'type_id.required' => 'Vui lòng chọn nhóm lý do thu/chi.',
            'type_id.exists' => 'Nhóm lý do thu/chi không tồn tại.',
            'cash_account_id.required' => 'Vui lòng chọn quỹ / tài khoản.',
            'cash_account_id.exists' => 'Quỹ / tài khoản không tồn tại.',
            'amount.required' => 'Vui lòng nhập số tiền.',
            'amount.min' => 'Số tiền phải lớn hơn 0.',
        ];
    }
}
