<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Sale\Entities\Voucher;

class GenerateBulkVouchersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_vouchers');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('prefix')) {
            $this->merge([
                'prefix' => Str::upper(trim((string) $this->input('prefix'))),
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
        $isPercent = $this->input('discount_type') === Voucher::DISCOUNT_TYPE_PERCENT;

        return [
            'prefix' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9\-_]*$/'],
            'random_length' => ['required', 'integer', 'min:4', 'max:16'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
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
            'prefix.regex' => 'Tiền tố mã voucher chỉ được chứa chữ cái, chữ số, dấu - hoặc _.',
            'random_length.min' => 'Độ dài phần ngẫu nhiên phải từ 4 đến 16 ký tự.',
            'quantity.min' => 'Số lượng mã cần sinh phải từ 1 đến 1.000 mã.',
            'quantity.max' => 'Mỗi đợt chỉ sinh tối đa 1.000 mã voucher.',
            'name.required' => 'Vui lòng nhập tên đợt phát hành voucher.',
            'ends_at.after_or_equal' => 'Thời điểm kết thúc phải sau hoặc bằng thời điểm bắt đầu.',
        ];
    }
}
