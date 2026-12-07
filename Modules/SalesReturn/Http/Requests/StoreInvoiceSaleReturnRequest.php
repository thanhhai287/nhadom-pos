<?php

namespace Modules\SalesReturn\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\SalesReturn\Services\SaleReturnService;

class StoreInvoiceSaleReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create_sale_returns');
    }

    public function rules(): array
    {
        return [
            'sale_id' => ['required', 'integer', 'exists:sales,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_detail_id' => ['required', 'integer', 'exists:sale_details,id'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
            'refund_method' => ['required', 'string', Rule::in(SaleReturnService::ALLOWED_REFUND_METHODS)],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'sale_id.required' => 'Vui lòng chọn hóa đơn gốc cần trả hàng.',
            'sale_id.exists' => 'Hóa đơn gốc không tồn tại.',
            'items.required' => 'Vui lòng chọn sản phẩm cần trả.',
            'items.*.quantity.min' => 'Số lượng trả không được nhỏ hơn 0.',
            'refund_method.required' => 'Vui lòng chọn phương thức hoàn tiền.',
            'refund_method.in' => 'Phương thức hoàn tiền không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do trả hàng.',
        ];
    }
}
