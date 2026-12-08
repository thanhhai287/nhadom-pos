<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreOnlineOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (is_string($items)) {
            $decoded = json_decode($items, true);
            if (is_array($decoded)) {
                $this->merge(['items' => $decoded]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'website_url' => ['nullable', 'string', 'max:255'],
            // Optional client-generated key (one per checkout attempt) so a double submit / network retry
            // returns the already-created order instead of creating a duplicate.
            'idempotency_key' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'customer_name' => ['required', 'string', 'max:191'],
            'customer_phone' => ['required', 'string', 'max:35'],
            'province_code' => ['required', 'string', 'max:20', 'exists:provinces,code'],
            'ward_code' => ['required', 'string', 'max:20', 'exists:wards,code'],
            'address_detail' => ['required', 'string', 'max:500'],
            'payment_method' => ['required', 'string', 'in:cod,vietqr,bank_transfer'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.variant_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_name.required' => 'Vui lòng nhập họ và tên người nhận hàng.',
            'customer_phone.required' => 'Vui lòng nhập số điện thoại liên hệ.',
            'province_code.required' => 'Vui lòng chọn Tỉnh/Thành phố.',
            'province_code.exists' => 'Tỉnh/Thành phố đã chọn không tồn tại.',
            'ward_code.required' => 'Vui lòng chọn Xã/Phường.',
            'ward_code.exists' => 'Xã/Phường đã chọn không tồn tại.',
            'address_detail.required' => 'Vui lòng nhập địa chỉ chi tiết (số nhà, tên đường).',
            'payment_method.required' => 'Vui lòng chọn phương thức thanh toán.',
            'payment_method.in' => 'Phương thức thanh toán chỉ hỗ trợ COD hoặc chuyển khoản VietQR.',
            'items.required' => 'Giỏ hàng đang trống. Vui lòng chọn sản phẩm trước khi đặt hàng.',
            'items.min' => 'Giỏ hàng cần có ít nhất 1 sản phẩm.',
            'idempotency_key.regex' => 'Mã chống gửi trùng đơn hàng không hợp lệ.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if (trim((string) $this->input('website_url', '')) !== '') {
                $v->errors()->add('website_url', 'Phát hiện biểu mẫu tự động không hợp lệ.');
            }
        });
    }
}
