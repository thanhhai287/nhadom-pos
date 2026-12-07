<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Setting\Entities\TaxIndustryGroup;

class UpdateTaxIndustryGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_settings');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge([
                'code' => strtoupper(trim($this->input('code'))),
            ]);
        }
    }

    public function rules(): array
    {
        $routeGroup = $this->route('taxIndustryGroup');
        $groupId = $routeGroup instanceof TaxIndustryGroup ? $routeGroup->id : (int) $routeGroup;

        return [
            'code' => ['required', 'string', 'max:60', Rule::unique('tax_industry_groups', 'code')->ignore($groupId)],
            'name' => ['required', 'string', 'max:255'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pit_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã nhóm ngành thuế.',
            'code.unique' => 'Mã nhóm ngành thuế này đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên nhóm ngành thuế.',
            'vat_rate.min' => 'Tỷ lệ % thuế GTGT không được nhỏ hơn 0.',
            'vat_rate.max' => 'Tỷ lệ % thuế GTGT không được vượt quá 100%.',
            'pit_rate.min' => 'Tỷ lệ % thuế TNCN không được nhỏ hơn 0.',
            'pit_rate.max' => 'Tỷ lệ % thuế TNCN không được vượt quá 100%.',
        ];
    }
}
