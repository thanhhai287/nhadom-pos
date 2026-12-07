<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SendDebtReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['access_debts', 'collect_customer_debt']);
    }

    public function rules(): array
    {
        return [
            'next_reminder_at' => ['nullable', 'date'],
        ];
    }
}
