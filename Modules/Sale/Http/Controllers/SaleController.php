<?php

namespace Modules\Sale\Http\Controllers;

use Carbon\Carbon;
use Modules\Sale\DataTables\SalesDataTable;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\ProductUnitService;
use Modules\Product\Services\ProductVariantService;
use Modules\Product\Services\StockService;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Http\Requests\StoreSaleRequest;
use Modules\Sale\Http\Requests\UpdateSaleRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Sale\Services\SaleService;
class SaleController extends Controller
{

    public function index(SalesDataTable $dataTable) {
        abort_if(Gate::denies('access_sales'), 403);
        $start_date = request()->start_date ?  Carbon::parse(request()->start_date)->startOfDay()->format('Y-m-d')  : now()->startOfDay()->format('Y-m-d');
        $end_date = request()->end_date ? Carbon::parse(request()->end_date)->endOfDay()->format('Y-m-d') : now()->format('Y-m-d');
        $hasAnySales = Sale::query()->visibleTo(auth()->user())->exists();
        return $dataTable->render('sale::index', compact(['start_date', 'end_date', 'hasAnySales']));
    }


    public function create() {
        abort_if(Gate::denies('create_sales'), 403);

        Cart::instance('sale')->destroy();

        return view('sale::create');
    }


    public function store(StoreSaleRequest $request) {
        // Never trust the client's total: recompute it from the server-side session cart with the
        // exact formula the Livewire cart renders into the hidden `total_amount` input
        // (Cart::total() = Σ line totals incl. the cart's global tax/discount; shipping is not used).
        // Line prices/discounts edited in the cart by users with create_sales remain authoritative.
        $cart = Cart::instance('sale');
        if ($cart->count() === 0) {
            throw ValidationException::withMessages([
                'total_amount' => ['Giỏ hàng đang trống. Vui lòng chọn ít nhất một sản phẩm.'],
            ]);
        }

        $computedTotal = (int) round((float) $cart->totalFloat());
        $paidAmount = (int) round((float) $request->paid_amount);

        if ($paidAmount < 0 || $paidAmount > $computedTotal) {
            throw ValidationException::withMessages([
                'paid_amount' => [sprintf(
                    'Số tiền khách trả phải từ 0 đến tổng giá trị đơn hàng (%s ₫).',
                    number_format($computedTotal, 0, ',', '.')
                )],
            ]);
        }

        DB::transaction(function () use ($request, $computedTotal, $paidAmount) {
            $due_amount = $computedTotal - $paidAmount;

            if ($due_amount == $computedTotal) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            $sale = Sale::create([
                'date' => $request->date,
                'customer_id' => 1,
                'user_id' => auth()->id(),
                'customer_name' => Customer::findOrFail(1)->customer_name,
                'tax_percentage' => 0,
                'discount_percentage' => 0,
                'shipping_amount' => 0 * 100,
                'paid_amount' => $paidAmount * 100,
                'total_amount' => $computedTotal * 100,
                'due_amount' => $due_amount * 100,
                'status' => $request->status,
                'payment_status' => $payment_status,
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => Cart::instance('sale')->tax() * 100,
                'discount_amount' => Cart::instance('sale')->discount() * 100,
            ]);

            $unitService = app(ProductUnitService::class);
            $variantService = app(ProductVariantService::class);
            $costingService = app(\Modules\Product\Services\CostingService::class);

            foreach (Cart::instance('sale')->content() as $cart_item) {
                $unitMeta = $unitService->resolveCartUnit((int) $cart_item->id, $cart_item->options);
                $variantMeta = $variantService->resolveCartVariant((int) $cart_item->id, $cart_item->options);
                $unitRatio = $unitMeta['unit_ratio'];
                $productModel = Product::without(['media'])->findOrFail((int) $cart_item->id);
                $variantModel = $variantMeta['variant_id']
                    ? \Modules\Product\Entities\ProductVariant::find($variantMeta['variant_id'])
                    : null;
                $lineCostVnd = $costingService->resolveLineCostAtSaleTime($productModel, $variantModel, $unitRatio);

                SaleDetails::create([
                    'sale_id' => $sale->id,
                    'product_id' => $cart_item->id,
                    'product_name' => $cart_item->name,
                    'product_code' => $cart_item->options->code,
                    'product_unit_id' => $unitMeta['product_unit_id'],
                    'unit_name' => $unitMeta['unit_name'],
                    'unit_ratio' => $unitRatio,
                    'variant_id' => $variantMeta['variant_id'],
                    'variant_label' => $variantMeta['variant_label'],
                    'quantity' => $cart_item->qty,
                    'price' => $cart_item->price * 100,
                    'unit_price' => $cart_item->options->unit_price * 100,
                    'cost_price' => $lineCostVnd * 100,
                    'sub_total' => $cart_item->options->sub_total * 100,
                    'product_discount_amount' => $cart_item->options->product_discount * 100,
                    'product_discount_type' => $cart_item->options->product_discount_type,
                    'product_tax_amount' => $cart_item->options->product_tax * 100,
                ]);

                if ($request->status == 'Shipped' || $request->status == 'Completed') {
                    app(StockService::class)->move(
                        product: (int) $cart_item->id,
                        quantityDelta: -(((int) $cart_item->qty) * $unitRatio),
                        type: StockMovement::TYPE_SALE,
                        reference: $sale,
                        note: 'Xuất bán đơn ' . $sale->reference,
                        userId: auth()->id(),
                        enforceStockCheck: true,
                        variantId: $variantMeta['variant_id']
                    );
                }
            }

            Cart::instance('sale')->destroy();

            if ($sale->paid_amount > 0) {
                SalePayment::create([
                    'date' => $request->date,
                    'reference' => 'INV/'.$sale->reference,
                    'amount' => $sale->paid_amount,
                    'sale_id' => $sale->id,
                    'payment_method' => $request->payment_method
                ]);
            }
        });

        toast('Đã tạo đơn bán hàng thành công!', 'success');

        return redirect()->route('sales.index');
    }


    public function show(Sale $sale) {
        abort_if(Gate::denies('access_sales'), 403);
        abort_if(!$sale->isVisibleTo(auth()->user()), 403);

        $relations = ['saleDetails', 'shippingProvince', 'shippingWard'];
        if (\Illuminate\Support\Facades\Schema::hasTable('shipments')) {
            $relations[] = 'shipments.cashVoucher';
            $relations[] = 'shipments.feeVoucher';
        }
        $sale->load($relations);

        $customer = Customer::findOrFail($sale->customer_id);

        return view('sale::show', compact('sale', 'customer'));
    }


    /**
     * Completed sales are immutable in their lines and money: re-creating the lines would bypass
     * stock, costing, return caps, loyalty and cashbook consistency. Only the note can be edited;
     * corrections go through Sale Returns or deleting the sale (full reversal).
     */
    public function edit(Sale $sale) {
        abort_if(Gate::denies('edit_sales'), 403);
        abort_if(!$sale->isVisibleTo(auth()->user()), 403);

        if ($sale->hasIssuedEInvoice()) {
            $msg = 'Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể chỉnh sửa.';
            return response()->json([
                'message' => $msg,
                'errors' => ['e_invoice' => [$msg]],
            ], 422);
        }

        $sale->load('saleDetails');

        return view('sale::edit', compact('sale'));
    }


    public function update(UpdateSaleRequest $request, Sale $sale) {
        abort_if(!$sale->isVisibleTo($request->user()), 403);

        if ($sale->hasIssuedEInvoice()) {
            $msg = 'Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể chỉnh sửa.';
            return response()->json([
                'message' => $msg,
                'errors' => ['e_invoice' => [$msg]],
            ], 422);
        }

        $note = $request->validated()['note'] ?? null;
        $note = is_string($note) && trim($note) !== '' ? trim($note) : null;

        $sale->update(['note' => $note]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã cập nhật ghi chú đơn bán hàng.',
                'sale_id' => $sale->id,
                'note' => $sale->note,
            ]);
        }

        toast('Đã cập nhật ghi chú đơn bán hàng!', 'info');

        return redirect()->route('sales.show', $sale);
    }


    public function destroy(Request $request, Sale $sale) {
        abort_if(Gate::denies('delete_sales'), 403);
        abort_if(!$sale->isVisibleTo($request->user()), 403);

        if ($sale->hasIssuedEInvoice()) {
            $msg = 'Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể xóa.';
            return response()->json([
                'message' => $msg,
                'errors' => ['e_invoice' => [$msg]],
            ], 422);
        }

        try {
            app(SaleService::class)->deleteSale($sale, $request->user());
        } catch (ValidationException $e) {
            $msg = (string) collect($e->errors())->flatten()->first();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $msg,
                    'errors' => $e->errors(),
                ], 422);
            }

            toast($msg, 'error');

            return redirect()->back();
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Đã xóa đơn bán hàng và hoàn kho, hoàn điểm, hoàn lượt khuyến mãi.']);
        }

        toast('Đã xóa đơn bán hàng (đã hoàn kho, điểm tích lũy và lượt khuyến mãi/voucher)!', 'warning');

        return redirect()->route('sales.index');
    }

    /**
     * @deprecated Use PosCheckoutController@store (POST /app/pos/checkout) instead.
     */
    public function storeSale(Request $request)
    {
        return app(PosCheckoutController::class)->storeLegacy($request);
    }
}
