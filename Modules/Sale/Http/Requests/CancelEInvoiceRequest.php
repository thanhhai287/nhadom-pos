<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CancelEInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_einvoices');
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Vui lòng nhập lý do hủy hóa đơn điện tử.',
        ];
    }
}
