<?php

namespace Modules\Adjustment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateStocktakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['create_stocktakes', 'approve_stocktakes']);
    }

    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.counted_quantity' => ['nullable', 'integer', 'min:0'],
            'items.*.is_counted' => ['nullable', 'boolean'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.counted_quantity.required' => 'Vui lòng nhập số lượng đếm thực tế.',
            'items.*.counted_quantity.integer' => 'Số lượng đếm thực tế phải là số nguyên.',
            'items.*.counted_quantity.min' => 'Số lượng đếm thực tế không được nhỏ hơn 0.',
        ];
    }
}
