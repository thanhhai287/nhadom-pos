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
class SaleController extends Controller
{

    public function index(SalesDataTable $dataTable) {
        abort_if(Gate::denies('access_sales'), 403);
        $start_date = request()->start_date ?  Carbon::parse(request()->start_date)->startOfDay()->format('Y-m-d')  : now()->startOfDay()->format('Y-m-d');
        $end_date = request()->end_date ? Carbon::parse(request()->end_date)->endOfDay()->format('Y-m-d') : now()->format('Y-m-d');
        $hasAnySales = Sale::query()->exists();
        return $dataTable->render('sale::index', compact(['start_date', 'end_date', 'hasAnySales']));
    }


    public function create() {
        abort_if(Gate::denies('create_sales'), 403);

        Cart::instance('sale')->destroy();

        return view('sale::create');
    }


    public function store(StoreSaleRequest $request) {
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
                'date' => $request->date,
                'customer_id' => 1,
                'user_id' => auth()->id(),
                'customer_name' => Customer::findOrFail(1)->customer_name,
                'tax_percentage' => 0,
                'discount_percentage' => 0,
                'shipping_amount' => 0 * 100,
                'paid_amount' => $request->paid_amount * 100,
                'total_amount' => $request->total_amount * 100,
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

        $relations = ['saleDetails', 'shippingProvince', 'shippingWard'];
        if (\Illuminate\Support\Facades\Schema::hasTable('shipments')) {
            $relations[] = 'shipments.cashVoucher';
            $relations[] = 'shipments.feeVoucher';
        }
        $sale->load($relations);

        $customer = Customer::findOrFail($sale->customer_id);

        return view('sale::show', compact('sale', 'customer'));
    }


    public function edit(Sale $sale) {
        abort_if(Gate::denies('edit_sales'), 403);

        if ($sale->hasIssuedEInvoice()) {
            $msg = 'Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể chỉnh sửa.';
            return response()->json([
                'message' => $msg,
                'errors' => ['e_invoice' => [$msg]],
            ], 422);
        }

        $sale_details = $sale->saleDetails;

        Cart::instance('sale')->destroy();

        $cart = Cart::instance('sale');

        foreach ($sale_details as $sale_detail) {
            $cart->add([
                'id'      => $sale_detail->product_id,
                'name'    => $sale_detail->product_name,
                'qty'     => $sale_detail->quantity,
                'price'   => $sale_detail->price,
                'weight'  => 1,
                'options' => [
                    'product_discount' => $sale_detail->product_discount_amount,
                    'product_discount_type' => $sale_detail->product_discount_type,
                    'sub_total'   => $sale_detail->sub_total,
                    'code'        => $sale_detail->product_code,
                    'stock'       => Product::findOrFail($sale_detail->product_id)->product_quantity,
                    'product_tax' => $sale_detail->product_tax_amount,
                    'unit_price'  => $sale_detail->unit_price
                ]
            ]);
        }

        return view('sale::edit', compact('sale'));
    }


    public function update(UpdateSaleRequest $request, Sale $sale) {
        if ($sale->hasIssuedEInvoice()) {
            $msg = 'Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể chỉnh sửa.';
            return response()->json([
                'message' => $msg,
                'errors' => ['e_invoice' => [$msg]],
            ], 422);
        }

        DB::transaction(function () use ($request, $sale) {
            $due_amount = $request->total_amount - $request->paid_amount;
            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            foreach ($sale->saleDetails as $sale_detail) {
                if ($sale->status == 'Shipped' || $sale->status == 'Completed') {
                    $prevRatio = max(1, (int) ($sale_detail->unit_ratio ?? 1));
                    app(StockService::class)->move(
                        product: (int) $sale_detail->product_id,
                        quantityDelta: ((int) $sale_detail->quantity) * $prevRatio,
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: $sale,
                        note: 'Hoàn kho để cập nhật đơn bán ' . $sale->reference,
                        userId: auth()->id(),
                        variantId: $sale_detail->variant_id ? (int) $sale_detail->variant_id : null
                    );
                }
                $sale_detail->delete();
            }

            $sale->update([
                'date' => $request->date,
                'reference' => $request->reference,
                'customer_id' => 1,
                'customer_name' => Customer::findOrFail(1)->customer_name,
                'tax_percentage' => 0,
                'discount_percentage' => 0,
                'shipping_amount' => 0 * 100,
                'paid_amount' => $request->paid_amount * 100,
                'total_amount' => $request->total_amount * 100,
                'due_amount' => 0 * 100,
                'status' => $request->status,
                'payment_status' => $payment_status,
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => 0 * 100,
                'discount_amount' => 0* 100,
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
                    'created_at' => $sale->created_at,
                    'updated_at' => $sale->updated_at,
                ]);

                if ($request->status == 'Shipped' || $request->status == 'Completed') {
                    app(StockService::class)->move(
                        product: (int) $cart_item->id,
                        quantityDelta: -(((int) $cart_item->qty) * $unitRatio),
                        type: StockMovement::TYPE_SALE,
                        reference: $sale,
                        note: 'Xuất bán (cập nhật) đơn ' . $sale->reference,
                        userId: auth()->id(),
                        enforceStockCheck: true,
                        variantId: $variantMeta['variant_id']
                    );
                }
            }

            Cart::instance('sale')->destroy();
        });

        toast('Đã cập nhật đơn bán hàng!', 'info');

        return redirect()->route('sales.index');
    }


    public function destroy(Sale $sale) {
        abort_if(Gate::denies('delete_sales'), 403);

        if ($sale->hasIssuedEInvoice()) {
            $msg = 'Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể xóa.';
            return response()->json([
                'message' => $msg,
                'errors' => ['e_invoice' => [$msg]],
            ], 422);
        }

        $sale->delete();

        toast('Đã xóa đơn bán hàng!', 'warning');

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
