<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReconcileShipmentCodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_shipments');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_method' => ['nullable', 'string', Rule::in(['Bank Transfer', 'Cash', 'bank_transfer', 'cash'])],
            'cash_account_id' => ['nullable', 'integer', 'min:1'],
            'record_shipping_fee' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
