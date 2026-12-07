<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\People\Http\Requests\AdjustLoyaltyPointsRequest;
use Modules\People\Services\LoyaltyService;

class CustomerLoyaltyController extends Controller
{
    public function __construct(
        private readonly LoyaltyService $loyaltyService
    ) {
    }

    public function adjust(AdjustLoyaltyPointsRequest $request, Customer $customer)
    {
        abort_if(Gate::denies('adjust_loyalty_points'), 403);

        $validated = $request->validated();
        $transaction = $this->loyaltyService->adjustManually(
            customerInput: $customer,
            signedPoints: (int) $validated['points'],
            note: (string) $validated['note'],
            user: $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'transaction' => $transaction,
                    'customer_points' => (int) $customer->fresh()->points,
                ],
            ]);
        }

        toast('Đã điều chỉnh điểm tích lũy của khách hàng!', 'success');

        return redirect()->route('customers.show', $customer->id);
    }
}
