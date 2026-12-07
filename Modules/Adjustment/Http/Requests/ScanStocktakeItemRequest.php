<?php

namespace Modules\Adjustment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ScanStocktakeItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['create_stocktakes', 'approve_stocktakes']);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:120'],
            'step' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập hoặc quét mã vạch / mã sản phẩm.',
        ];
    }
}
