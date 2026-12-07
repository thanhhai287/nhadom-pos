<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateCashbookSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_settings');
    }

    public function rules(): array
    {
        return [
            'cash_account_cash_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'cash_account_bank_transfer_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'cash_account_card_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'cash_account_ewallet_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'cash_account_cash_id.exists' => 'Quỹ tiền mặt đã chọn không tồn tại.',
            'cash_account_bank_transfer_id.exists' => 'Tài khoản chuyển khoản đã chọn không tồn tại.',
            'cash_account_card_id.exists' => 'Tài khoản thanh toán thẻ đã chọn không tồn tại.',
            'cash_account_ewallet_id.exists' => 'Ví điện tử đã chọn không tồn tại.',
        ];
    }
}
