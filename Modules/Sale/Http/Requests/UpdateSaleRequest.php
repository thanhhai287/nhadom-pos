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

    public function rules()
    {
        return [
            'customer_id' => 'nullable|numeric',
            'reference' => 'nullable|string|max:255',
            'tax_percentage' => 'nullable|integer|min:0|max:100',
            'discount_percentage' => 'nullable|integer|min:0|max:100',
            'shipping_amount' => 'nullable|numeric',
            'total_amount' => 'required|numeric',
            'paid_amount' => 'required|numeric:',
            'status' => 'required|string|max:255',
            'payment_method' => 'required|string|max:255',
            'note' => 'nullable|string|max:1000',
        ];
    }

    public function authorize()
    {
        return Gate::allows('edit_sales');
    }
}
