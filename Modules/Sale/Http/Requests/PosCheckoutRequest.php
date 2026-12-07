<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PosCheckoutRequest extends FormRequest
{
    public const ALLOWED_PAYMENT_METHODS = ['cash', 'bank_transfer', 'card', 'ewallet', 'points'];

    public function authorize(): bool
    {
        return Gate::allows('create_pos_sales');
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
            'items.*.discount' => ['nullable', 'array'],
            'items.*.discount.type' => ['required_with:items.*.discount', 'string', Rule::in(['amount', 'percent'])],
            'items.*.discount.value' => ['required_with:items.*.discount', 'numeric', 'min:0'],
            'order_discount' => ['nullable', 'array'],
            'order_discount.type' => ['required_with:order_discount', 'string', Rule::in(['amount', 'percent'])],
            'order_discount.value' => ['required_with:order_discount', 'numeric', 'min:0'],
            'promotion_ids' => ['nullable', 'array', 'max:50'],
            'promotion_ids.*' => ['integer', 'min:1'],
            'voucher_code' => ['nullable', 'string', 'max:80'],
            'payments' => ['nullable', 'array', 'max:10'],
            'payments.*.method' => ['required', 'string', Rule::in(self::ALLOWED_PAYMENT_METHODS)],
            'payments.*.amount' => ['required', 'integer', 'min:0'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'note' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['nullable', 'string', Rule::in(self::ALLOWED_PAYMENT_METHODS)],
            'paid_amount' => ['nullable', 'integer', 'min:0'],
            'client_uuid' => ['required', 'uuid'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $input = $validator->getData();
            $hasPaymentsArray = array_key_exists('payments', $input) && is_array($input['payments']);

            if (!$hasPaymentsArray) {
                if (!isset($input['payment_method']) || $input['payment_method'] === '') {
                    $validator->errors()->add('payment_method', 'Vui lòng chọn phương thức thanh toán.');
                }
                if (!array_key_exists('paid_amount', $input) || $input['paid_amount'] === null || $input['paid_amount'] === '') {
                    $validator->errors()->add('paid_amount', 'Vui lòng nhập số tiền thanh toán.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Giỏ hàng không được để trống.',
            'items.min' => 'Giỏ hàng phải có ít nhất 1 sản phẩm.',
            'items.max' => 'Một đơn hàng không được vượt quá 200 dòng sản phẩm.',
            'items.*.discount.type.in' => 'Loại chiết khấu dòng hàng không hợp lệ.',
            'items.*.discount.value.min' => 'Chiết khấu dòng hàng không được nhỏ hơn 0.',
            'order_discount.type.in' => 'Loại chiết khấu đơn hàng không hợp lệ.',
            'order_discount.value.min' => 'Chiết khấu đơn hàng không được nhỏ hơn 0.',
            'payments.*.method.in' => 'Phương thức thanh toán không hợp lệ.',
            'payments.*.amount.min' => 'Số tiền thanh toán không được nhỏ hơn 0.',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ.',
            'paid_amount.min' => 'Số tiền thanh toán không được nhỏ hơn 0.',
        ];
    }
}
