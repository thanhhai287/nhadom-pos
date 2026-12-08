<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PosCheckoutRequest extends FormRequest
{
    public const ALLOWED_PAYMENT_METHODS = ['cash', 'bank_transfer', 'card', 'ewallet', 'points'];

    /** Upper bounds keep every ×100 BIGINT money column far from overflow. */
    public const MAX_LINE_QUANTITY = 100000;
    public const MAX_MONEY_VND = 100000000000; // 100 tỷ ₫

    public function authorize(): bool
    {
        return Gate::allows('create_pos_sales');
    }

    protected function prepareForValidation(): void
    {
        $cleanFields = [];
        foreach (['buyer_tax_code', 'buyer_company_name', 'buyer_company_address', 'buyer_email'] as $field) {
            if ($this->has($field)) {
                $val = $this->input($field);
                $trimmed = is_string($val) ? trim($val) : $val;
                $cleanFields[$field] = ($trimmed === '') ? null : $trimmed;
            }
        }
        if (!empty($cleanFields)) {
            $this->merge($cleanFields);
        }
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:' . self::MAX_LINE_QUANTITY],
            'items.*.note' => ['nullable', 'string', 'max:500'],
            'items.*.discount' => ['nullable', 'array'],
            'items.*.discount.type' => ['required_with:items.*.discount', 'string', Rule::in(['amount', 'percent'])],
            'items.*.discount.value' => ['required_with:items.*.discount', 'numeric', 'min:0', 'max:' . self::MAX_MONEY_VND],
            'order_discount' => ['nullable', 'array'],
            'order_discount.type' => ['required_with:order_discount', 'string', Rule::in(['amount', 'percent'])],
            'order_discount.value' => ['required_with:order_discount', 'numeric', 'min:0', 'max:' . self::MAX_MONEY_VND],
            'promotion_ids' => ['nullable', 'array', 'max:50'],
            'promotion_ids.*' => ['integer', 'min:1'],
            'voucher_code' => ['nullable', 'string', 'max:80'],
            'payments' => ['nullable', 'array', 'max:10'],
            'payments.*.method' => ['required', 'string', Rule::in(self::ALLOWED_PAYMENT_METHODS)],
            'payments.*.amount' => ['required', 'integer', 'min:0', 'max:' . self::MAX_MONEY_VND],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'buyer_tax_code' => ['nullable', 'string', 'regex:/\A\d{10}(?:-\d{3})?\z/'],
            'buyer_company_name' => ['nullable', 'string', 'max:255'],
            'buyer_company_address' => ['nullable', 'string', 'max:500'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['nullable', 'string', Rule::in(self::ALLOWED_PAYMENT_METHODS)],
            'paid_amount' => ['nullable', 'integer', 'min:0', 'max:' . self::MAX_MONEY_VND],
            'client_expected_total' => ['nullable', 'integer', 'min:0', 'max:' . self::MAX_MONEY_VND],
            'is_offline_sync' => ['nullable', 'boolean'],
            // Client clock time when an offline-queued sale was made (ISO-8601 with offset); the
            // server only trusts it within [now - 7 days, now + 5 minutes] (see SaleService).
            'offline_sold_at' => ['nullable', 'string', 'max:40', 'date'],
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
            'items.*.discount.value.max' => 'Chiết khấu dòng hàng vượt quá giới hạn cho phép.',
            'items.*.quantity.max' => 'Số lượng mỗi dòng sản phẩm không được vượt quá 100.000.',
            'items.*.quantity.min' => 'Số lượng mỗi dòng sản phẩm phải lớn hơn 0.',
            'order_discount.type.in' => 'Loại chiết khấu đơn hàng không hợp lệ.',
            'order_discount.value.min' => 'Chiết khấu đơn hàng không được nhỏ hơn 0.',
            'order_discount.value.max' => 'Chiết khấu đơn hàng vượt quá giới hạn cho phép.',
            'payments.*.method.in' => 'Phương thức thanh toán không hợp lệ.',
            'payments.*.amount.min' => 'Số tiền thanh toán không được nhỏ hơn 0.',
            'payments.*.amount.max' => 'Số tiền thanh toán vượt quá giới hạn cho phép (100 tỷ ₫).',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ.',
            'paid_amount.min' => 'Số tiền thanh toán không được nhỏ hơn 0.',
            'paid_amount.max' => 'Số tiền thanh toán vượt quá giới hạn cho phép (100 tỷ ₫).',
            'client_expected_total.max' => 'Tổng tiền đơn hàng vượt quá giới hạn cho phép.',
            'offline_sold_at.date' => 'Thời điểm bán ngoại tuyến không hợp lệ.',
            'buyer_tax_code.regex' => 'Mã số thuế xuất hóa đơn phải gồm đúng 10 chữ số hoặc 13 số có gạch ngang (xxxxxxxxxx-xxx).',
            'buyer_email.email' => 'Email nhận hóa đơn điện tử không đúng định dạng.',
        ];
    }
}
