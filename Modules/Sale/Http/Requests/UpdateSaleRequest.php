<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Gate;
use Modules\Sale\Entities\Sale;

class UpdateSaleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (!Gate::allows('edit_sales')) {
            return;
        }

        $routeSale = $this->route('sale');
        $saleModel = $routeSale instanceof Sale
            ? $routeSale
            : ($routeSale ? Sale::query()->find((int) $routeSale) : null);

        if ($saleModel !== null && $saleModel->hasIssuedEInvoice()) {
            $msg = 'Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể chỉnh sửa.';
            throw new HttpResponseException(
                response()->json([
                    'message' => $msg,
                    'errors' => [
                        'e_invoice' => [$msg],
                    ],
                ], 422)
            );
        }
    }

    /**
     * Only non-financial fields are editable on an existing sale (lines, customer, amounts,
     * status and payments are immutable here; use Sale Returns / Sale Payments / delete instead).
     */
    public function rules()
    {
        return [
            'note' => 'nullable|string|max:1000',
        ];
    }

    public function messages()
    {
        return [
            'note.max' => 'Ghi chú đơn hàng không được vượt quá 1000 ký tự.',
        ];
    }

    public function authorize()
    {
        return Gate::allows('edit_sales');
    }
}
