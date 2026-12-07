<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Sale\Entities\BankTransaction;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Services\BankReconciliationService;

class BankWebhookController extends Controller
{
    public function __construct(
        private readonly BankReconciliationService $reconciliationService
    ) {
    }

    public function handle(Request $request, string $provider): JsonResponse
    {
        $adapter = $this->reconciliationService->resolveProvider($provider);
        if ($adapter === null) {
            return response()->json([
                'message' => 'Nhà cung cấp webhook không được hỗ trợ.',
            ], 404);
        }

        if (!$adapter->verifySignature($request)) {
            return response()->json([
                'message' => 'Chữ ký xác thực webhook không hợp lệ.',
            ], 401);
        }

        $incoming = $adapter->parseTransaction($request);
        $result = $this->reconciliationService->process($incoming);

        return response()->json([
            'status' => $result['duplicate'] ? 'duplicate' : 'processed',
            'matched' => $result['matched'],
            'matched_sale_id' => $result['transaction']->matched_sale_id,
            'payment_ref' => $result['transaction']->payment_ref,
        ], 200);
    }

    public function paymentStatus(Request $request, string $paymentRef): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $normalizedRef = strtoupper(trim($paymentRef));
        $expectedAmountVnd = $request->filled('amount') ? max(0, (int) $request->query('amount')) : null;

        $sale = Sale::query()->where('payment_ref', $normalizedRef)->first();

        $txQuery = BankTransaction::query()->where('payment_ref', $normalizedRef);
        if ($expectedAmountVnd !== null && $expectedAmountVnd > 0) {
            $txQuery->where('amount', $expectedAmountVnd * 100);
        }
        $matchedTx = $txQuery->latest('id')->first();

        $received = false;
        if ($sale !== null && $sale->bank_confirmed_at !== null) {
            $received = true;
        } elseif ($matchedTx !== null) {
            $received = true;
        }

        return response()->json([
            'payment_ref' => $normalizedRef,
            'received' => $received,
            'received_amount' => $matchedTx ? (int) round($matchedTx->amount) : null,
            'matched_sale_id' => $sale?->id ?? $matchedTx?->matched_sale_id,
            'payment_status' => $sale?->payment_status,
        ]);
    }
}
