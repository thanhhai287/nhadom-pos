<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Sale\Entities\Shipment;

class StoreShipmentRequest extends FormRequest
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
            'provider' => ['required', 'string', Rule::in([Shipment::PROVIDER_GHN, Shipment::PROVIDER_GHTK])],
            'fee_payer' => ['nullable', 'string', Rule::in([Shipment::FEE_PAYER_SHOP, Shipment::FEE_PAYER_BUYER])],
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:500000'],
            'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'receiver_name' => ['nullable', 'string', 'max:255'],
            'receiver_phone' => ['nullable', 'string', 'max:30'],
            'receiver_address' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
            'to_district_id' => ['nullable', 'integer', 'min:1'],
            'to_ward_code' => ['nullable', 'string', 'max:30'],
            'required_note' => ['nullable', 'string', 'max:50'],
        ];
    }
}
