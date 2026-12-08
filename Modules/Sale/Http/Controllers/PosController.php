<?php

namespace Modules\Sale\Http\Controllers;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

class PosController extends Controller
{

    public function index() {
        Cart::instance('sale')->destroy();

        $posPermissions = array_values(array_filter([
            Gate::allows('create_pos_sales') ? 'create_pos_sales' : null,
            Gate::allows('pos_discount') ? 'pos_discount' : null,
            Gate::allows('pos_sell_on_credit') ? 'pos_sell_on_credit' : null,
            Gate::allows('create_sale_returns') ? 'create_sale_returns' : null,
        ]));

        $s = settings();
        $vietqrConfig = [
            'enabled' => (bool) ($s->vietqr_enabled ?? true),
            'bank_bin' => (string) ($s->bank_bin ?? ''),
            'bank_short_name' => (string) ($s->bank_short_name ?? ''),
            'bank_account_no' => (string) ($s->bank_account_no ?? ''),
            'bank_account_name' => (string) ($s->bank_account_name ?? ''),
            'template' => (string) ($s->vietqr_template ?: 'compact2'),
            'webhook_polling_enabled' => (bool) config('services.bank_webhook.polling_enabled', false),
        ];

        $receiptConfig = [
            'paper_size' => strtolower((string) ($s->receipt_paper_size ?: 'k80')),
            'auto_print' => (bool) ($s->receipt_auto_print ?? false),
        ];

        $shiftService = app(\Modules\Sale\Services\CashShiftService::class);
        $shiftCtrl = app(\Modules\Sale\Http\Controllers\CashShiftController::class);
        $openShift = auth()->user() ? $shiftService->getOpenShiftForUser(auth()->user()) : null;
        if ($openShift) {
            $openShift->load('user');
        }

        $shiftConfig = [
            'require_shift' => (bool) ($s->require_shift ?? false),
            'current_url' => route('app.pos.shift.current', [], false),
            'open_url' => route('app.pos.shift.open', [], false),
            'shift' => $openShift ? $shiftCtrl->formatShiftPayload($openShift) : null,
            'summary' => $openShift ? $shiftService->summarizeShift($openShift) : null,
        ];

        $loyaltyConfig = app(\Modules\People\Services\LoyaltyService::class)->resolveConfig($s);

        return view('sale::pos.index', compact(
            'posPermissions',
            'vietqrConfig',
            'receiptConfig',
            'shiftConfig',
            'loyaltyConfig'
        ));
    }

    public function customerDisplay(): Renderable
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $s = settings();
        $rawStoreName = trim((string) ($s->company_name ?? ''));
        $storeName = ($rawStoreName !== '' && strcasecmp($rawStoreName, 'Triangle POS') !== 0)
            ? $rawStoreName
            : 'Nha Dom POS';

        $vietqrConfig = [
            'enabled' => (bool) ($s->vietqr_enabled ?? true),
            'bank_bin' => (string) ($s->bank_bin ?? ''),
            'bank_short_name' => (string) ($s->bank_short_name ?? ''),
            'bank_account_no' => (string) ($s->bank_account_no ?? ''),
            'bank_account_name' => (string) ($s->bank_account_name ?? ''),
            'template' => (string) ($s->vietqr_template ?: 'compact2'),
        ];

        return view('sale::pos.customer-display', compact('storeName', 'vietqrConfig'));
    }

    public function csrfToken(Request $request): JsonResponse
    {
        if (!auth()->check()) {
            return response()->json([
                'message' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại để tiếp tục đồng bộ.',
            ], 401, [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        }

        abort_if(Gate::denies('create_pos_sales'), 403);

        return response()->json([
            'csrf_token' => csrf_token(),
        ], 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }


    /**
     * Retired legacy Livewire POS checkout (it trusted client-computed totals and prices).
     * The POS now checks out through POST /app/pos/checkout (PosCheckoutController@store),
     * which recomputes every amount server-side.
     */
    public function store(Request $request)
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $message = 'Chức năng thanh toán POS cũ đã ngừng sử dụng. Vui lòng tải lại màn hình bán hàng (POS) để thanh toán.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 410);
        }

        abort(410, $message);
    }
}
