<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Sale\Entities\Voucher;

class SaveVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_vouchers');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => Str::upper(trim((string) $this->input('code'))),
            ]);
        }

        foreach (['max_discount_amount', 'usage_limit_total', 'usage_limit_per_customer', 'starts_at', 'ends_at'] as $nullableKey) {
            if ($this->input($nullableKey) === '') {
                $this->merge([$nullableKey => null]);
            }
        }
    }

    public function rules(): array
    {
        $voucherId = $this->route('voucher')?->id ?? $this->route('voucher');
        $isPercent = $this->input('discount_type') === Voucher::DISCOUNT_TYPE_PERCENT;

        return [
            'code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[A-Z0-9\-_]+$/',
                Rule::unique('vouchers', 'code')->ignore($voucherId),
            ],
            'name' => ['required', 'string', 'max:200'],
            'discount_type' => [
                'required',
                'string',
                Rule::in([Voucher::DISCOUNT_TYPE_AMOUNT, Voucher::DISCOUNT_TYPE_PERCENT]),
            ],
            'discount_value' => $isPercent
                ? ['required', 'integer', 'min:1', 'max:100']
                : ['required', 'integer', 'min:1', 'max:1000000000'],
            'max_discount_amount' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'min_order_amount' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'usage_limit_total' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_stackable' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã voucher.',
            'code.regex' => 'Mã voucher chỉ được chứa chữ cái, chữ số, dấu gạch ngang (-) và gạch dưới (_).',
            'code.unique' => 'Mã voucher này đã tồn tại trong hệ thống.',
            'name.required' => 'Vui lòng nhập tên chương trình voucher.',
            'discount_type.in' => 'Loại giảm giá không hợp lệ.',
            'discount_value.required' => 'Vui lòng nhập giá trị giảm.',
            'discount_value.min' => 'Giá trị giảm phải lớn hơn 0.',
            'discount_value.max' => 'Giá trị giảm phần trăm không được vượt quá 100%.',
            'ends_at.after_or_equal' => 'Thời điểm kết thúc phải sau hoặc bằng thời điểm bắt đầu.',
        ];
    }
}
