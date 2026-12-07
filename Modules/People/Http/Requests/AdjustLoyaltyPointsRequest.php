<?php

namespace Modules\People\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AdjustLoyaltyPointsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('adjust_loyalty_points');
    }

    public function rules(): array
    {
        return [
            'points' => ['required', 'integer', 'not_in:0'],
            'note' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'points.required' => 'Vui lòng nhập số điểm cần cộng hoặc trừ.',
            'points.integer' => 'Số điểm điều chỉnh phải là số nguyên.',
            'points.not_in' => 'Số điểm điều chỉnh phải khác 0.',
            'note.required' => 'Vui lòng nhập lý do điều chỉnh điểm tích lũy.',
            'note.max' => 'Ghi chú điều chỉnh không được vượt quá 500 ký tự.',
        ];
    }
}
