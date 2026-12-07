<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PosCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_pos_sales');
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'note' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required', 'string', Rule::in(['cash', 'bank_transfer'])],
            'paid_amount' => ['required', 'integer', 'min:0'],
            'client_uuid' => ['required', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Giỏ hàng không được để trống.',
            'items.min' => 'Giỏ hàng phải có ít nhất 1 sản phẩm.',
            'items.max' => 'Một đơn hàng không được vượt quá 200 dòng sản phẩm.',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ.',
        ];
    }
}
