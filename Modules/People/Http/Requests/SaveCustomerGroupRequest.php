<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveCustomerGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_customer_groups');
    }

    public function rules(): array
    {
        $groupId = $this->route('customerGroup')?->id ?? $this->route('customerGroup');

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:80',
                Rule::unique('customer_groups', 'code')->ignore($groupId),
            ],
            'default_discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'min_spend' => ['nullable', 'numeric', 'min:0'],
            'auto_upgrade' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên nhóm khách hàng.',
            'code.required' => 'Vui lòng nhập mã nhóm khách hàng.',
            'code.unique' => 'Mã nhóm khách hàng này đã tồn tại.',
        ];
    }
}
