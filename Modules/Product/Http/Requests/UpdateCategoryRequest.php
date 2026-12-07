<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_product_categories');
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('tax_industry_group_id') === '') {
            $this->merge(['tax_industry_group_id' => null]);
        }
    }

    public function rules(): array
    {
        $categoryId = (int) ($this->route('product_category') ?? $this->route('id'));

        return [
            'category_code' => ['required', 'string', 'max:255', Rule::unique('categories', 'category_code')->ignore($categoryId)],
            'category_name' => ['required', 'string', 'max:255'],
            'tax_industry_group_id' => ['nullable', 'integer', 'exists:tax_industry_groups,id'],
        ];
    }
}
