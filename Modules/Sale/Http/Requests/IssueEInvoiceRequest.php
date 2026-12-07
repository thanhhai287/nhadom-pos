<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class IssueEInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_einvoices');
    }

    public function rules(): array
    {
        return [];
    }
}
