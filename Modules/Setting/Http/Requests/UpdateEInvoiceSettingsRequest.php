<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Sale\Services\EInvoiceService;

class UpdateEInvoiceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_settings');
    }

    public function rules(): array
    {
        return [
            'einvoice_issue_mode' => ['required', 'string', Rule::in(array_keys(EInvoiceService::ISSUE_MODES))],
        ];
    }

    public function messages(): array
    {
        return [
            'einvoice_issue_mode.in' => 'Chế độ phát hành hóa đơn điện tử không hợp lệ.',
        ];
    }
}
