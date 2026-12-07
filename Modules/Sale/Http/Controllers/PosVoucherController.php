<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Sale\Http\Requests\ValidatePosVoucherRequest;
use Modules\Sale\Services\VoucherService;

class PosVoucherController extends Controller
{
    public function __construct(
        private readonly VoucherService $voucherService
    ) {
    }

    public function validateCode(ValidatePosVoucherRequest $request): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $validated = $request->validated();
        $result = $this->voucherService->validateForPos(
            rawCode: (string) $validated['code'],
            orderSubtotalVnd: (int) $validated['order_subtotal'],
            payableAfterPromotionsVnd: isset($validated['payable_after_promotions'])
                ? (int) $validated['payable_after_promotions']
                : null,
            customerId: isset($validated['customer_id']) ? (int) $validated['customer_id'] : null
        );

        return response()->json([
            'data' => $result,
        ]);
    }
}
