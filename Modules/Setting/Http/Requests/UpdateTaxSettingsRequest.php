<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateTaxSettingsRequest extends FormRequest
{
    public const TAX_CODE_REGEX = '/\A\d{10}(?:-\d{3})?\z/';

    public function authorize(): bool
    {
        return Gate::allows('access_settings');
    }

    protected function prepareForValidation(): void
    {
        $rawTaxCode = $this->input('tax_code');
        $normalizedTaxCode = is_string($rawTaxCode) ? trim($rawTaxCode) : $rawTaxCode;
        if ($normalizedTaxCode === '') {
            $normalizedTaxCode = null;
        }

        $rawThreshold = $this->input('tax_revenue_threshold');
        if (is_string($rawThreshold) && trim($rawThreshold) === '') {
            $rawThreshold = null;
        }

        $this->merge([
            'tax_code' => $normalizedTaxCode,
            'tax_revenue_threshold' => $rawThreshold,
        ]);
    }

    public function rules(): array
    {
        return [
            'tax_code' => ['nullable', 'string', 'regex:' . self::TAX_CODE_REGEX],
            'business_type' => ['nullable', 'string', 'max:120'],
            'tax_method' => ['nullable', 'string', 'max:120'],
            'primary_industry' => ['nullable', 'string', 'max:255'],
            'tax_revenue_threshold' => ['nullable', 'numeric', 'min:0'],
            'tax_threshold_note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'tax_code.regex' => 'Mã số thuế phải gồm đúng 10 chữ số (xxxxxxxxxx) hoặc 13 số có gạch ngang (xxxxxxxxxx-xxx).',
            'tax_revenue_threshold.numeric' => 'Ngưỡng doanh thu cảnh báo phải là số hợp lệ.',
            'tax_revenue_threshold.min' => 'Ngưỡng doanh thu cảnh báo không được nhỏ hơn 0.',
        ];
    }
}
