<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AdjustDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_credit_limits');
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'not_in:0'],
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Vui lòng nhập số tiền điều chỉnh công nợ.',
            'amount.not_in' => 'Số tiền điều chỉnh công nợ phải khác 0.',
            'note.required' => 'Vui lòng nhập lý do điều chỉnh công nợ.',
            'note.min' => 'Lý do điều chỉnh phải có ít nhất 3 ký tự.',
        ];
    }
}
