<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CompleteOnlineOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_online_orders');
    }

    public function rules(): array
    {
        return [
            'collect_payment' => ['nullable', 'boolean'],
            'payment_method' => ['nullable', 'string', 'in:cash,cod,bank_transfer,vietqr'],
        ];
    }
}
