<?php

namespace Modules\Cashbook\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class VoidCashVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('void_cash_vouchers');
    }

    public function rules(): array
    {
        return [
            'void_reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'void_reason.required' => 'Vui lòng nhập lý do hủy phiếu.',
            'void_reason.min' => 'Lý do hủy phiếu phải có ít nhất 3 ký tự.',
        ];
    }
}
