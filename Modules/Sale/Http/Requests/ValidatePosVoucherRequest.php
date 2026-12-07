<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ValidatePosVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_pos_sales');
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:80'],
            'order_subtotal' => ['required', 'integer', 'min:0'],
            'payable_after_promotions' => ['nullable', 'integer', 'min:0'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã giảm giá.',
            'order_subtotal.required' => 'Thiếu giá trị tạm tính của đơn hàng.',
        ];
    }
}
