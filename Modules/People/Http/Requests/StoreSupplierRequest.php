<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_suppliers');
    }

    public function rules(): array
    {
        return [
            'supplier_name' => ['required', 'string', 'max:255'],
            'supplier_phone' => ['required', 'string', 'max:40'],
            'supplier_email' => ['nullable', 'email', 'max:255'],
            'province_code' => ['nullable', 'string', 'max:10'],
            'ward_code' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'supplier_name.required' => 'Vui lòng nhập tên nhà cung cấp.',
            'supplier_phone.required' => 'Vui lòng nhập số điện thoại nhà cung cấp.',
            'supplier_email.email' => 'Địa chỉ email không đúng định dạng.',
        ];
    }
}
