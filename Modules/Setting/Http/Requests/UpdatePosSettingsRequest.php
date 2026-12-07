<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdatePosSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access_settings');
    }

    public function rules(): array
    {
        return [
            'require_shift' => ['nullable', 'boolean'],
            'allow_negative_stock' => ['nullable', 'boolean'],
        ];
    }
}
