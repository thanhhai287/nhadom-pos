<?php

namespace Modules\Sale\Http\Controllers;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\StockService;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Http\Requests\StorePosSaleRequest;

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


    public function store(StorePosSaleRequest $request) {
        DB::transaction(function () use ($request) {
            $due_amount = $request->total_amount - $request->paid_amount;

            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            $sale = Sale::create([
                'date' => now()->format('Y-m-d'),
                'reference' => 'PSL',
                'customer_id' => 1,
                'customer_name' => Customer::findOrFail(1)->customer_name,
                'tax_percentage' => 0,
                'discount_percentage' => 0,
                'shipping_amount' => 0 * 100,
                'paid_amount' => $request->paid_amount * 100,
                'total_amount' => $request->total_amount * 100,
                'due_amount' => $due_amount * 100,
                'status' => 'Completed',
                'payment_status' => $payment_status,
                'payment_method' => 'Cash',
                'note' => $request->note,
                'tax_amount' => Cart::instance('sale')->tax() * 100,
                'discount_amount' => Cart::instance('sale')->discount() * 100,
            ]);

            foreach (Cart::instance('sale')->content() as $cart_item) {
                SaleDetails::create([
                    'sale_id' => $sale->id,
                    'product_id' => $cart_item->id,
                    'product_name' => $cart_item->name,
                    'product_code' => '',
                    'quantity' => $cart_item->qty,
                    'price' => $cart_item->price * 100,
                    'unit_price' => 0,
                    'sub_total' => $cart_item->options->sub_total * 100,
                    'product_discount_amount' => $cart_item->options->product_discount * 100,
                    'product_discount_type' => $cart_item->options->product_discount_type,
                    'product_tax_amount' => $cart_item->options->product_tax != null ? $cart_item->options->product_tax : 0 * 100,
                ]);

                app(StockService::class)->move(
                    product: (int) $cart_item->id,
                    quantityDelta: -((int) $cart_item->qty),
                    type: StockMovement::TYPE_SALE,
                    reference: $sale,
                    note: 'Xuất bán POS đơn ' . $sale->reference,
                    userId: auth()->id(),
                    enforceStockCheck: true
                );
            }

            Cart::instance('sale')->destroy();

            if ($sale->paid_amount > 0) {
                SalePayment::create([
                    'date' => now()->format('Y-m-d'),
                    'reference' => 'INV/'.$sale->reference,
                    'amount' => $sale->paid_amount,
                    'sale_id' => $sale->id,
                    'payment_method' => 'Cash'
                ]);
            }
        });

        toast('Thành công', 'success');

        return redirect()->route('app.pos.index');
    }
}
