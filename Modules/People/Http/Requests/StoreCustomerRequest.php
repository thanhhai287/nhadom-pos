<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_customers');
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other'])],
            'birthday' => ['nullable', 'date'],
            'province_code' => ['nullable', 'string', 'max:10'],
            'ward_code' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
            'customer_group_id' => ['nullable', 'integer', 'exists:customer_groups,id'],
            'credit_limit_amount' => ['nullable', 'numeric', 'min:0'],
            'credit_limit_days' => ['nullable', 'integer', 'min:0'],
            'credit_limit_mode' => ['nullable', 'string', Rule::in(['block', 'warn'])],
            'next_reminder_at' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_name.required' => 'Vui lòng nhập tên khách hàng.',
            'customer_phone.required' => 'Vui lòng nhập số điện thoại khách hàng.',
            'customer_email.email' => 'Địa chỉ email không đúng định dạng.',
        ];
    }
}
