<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BatchIssueEInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_einvoices');
    }

    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.date' => 'Ngày phát hành hàng loạt không hợp lệ.',
        ];
    }
}
