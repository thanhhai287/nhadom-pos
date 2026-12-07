<?php

namespace Modules\SalesReturn\Http\Controllers;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Http\Request;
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
use Modules\SalesReturn\DataTables\SaleReturnsDataTable;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Modules\SalesReturn\Http\Requests\StoreInvoiceSaleReturnRequest;
use Modules\SalesReturn\Http\Requests\StoreSaleReturnRequest;
use Modules\SalesReturn\Http\Requests\UpdateSaleReturnRequest;
use Modules\SalesReturn\Services\SaleReturnService;

class SalesReturnController extends Controller
{
    public function __construct(
        private readonly SaleReturnService $saleReturnService
    ) {
    }

    public function index(SaleReturnsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_sale_returns'), 403);

        return $dataTable->render('salesreturn::index');
    }

    public function create(Request $request)
    {
        abort_if(Gate::denies('create_sale_returns'), 403);

        $selectedSale = null;
        $returnableLines = [];
        $searchError = null;
        $searchReference = trim((string) $request->query('reference', ''));

        if ($request->filled('sale_id')) {
            $selectedSale = Sale::with(['saleDetails', 'user'])->find((int) $request->query('sale_id'));
            if (!$selectedSale) {
                $searchError = 'Không tìm thấy hóa đơn gốc theo mã đã chọn.';
            }
        } elseif ($searchReference !== '') {
            $selectedSale = Sale::with(['saleDetails', 'user'])
                ->where('reference', $searchReference)
                ->first();

            if (!$selectedSale) {
                $searchError = sprintf('Không tìm thấy hóa đơn bán hàng có mã "%s".', $searchReference);
            }
        }

        if ($selectedSale) {
            $searchReference = $selectedSale->reference;
            $returnableLines = array_values($this->saleReturnService->buildReturnableLines($selectedSale));
        }

        $recentSales = Sale::query()
            ->where('status', 'Completed')
            ->latest('id')
            ->limit(15)
            ->get(['id', 'reference', 'date', 'customer_name', 'total_amount']);

        return view('salesreturn::create', compact(
            'selectedSale',
            'returnableLines',
            'searchReference',
            'searchError',
            'recentSales'
        ));
    }

    public function storeFromSale(StoreInvoiceSaleReturnRequest $request)
    {
        abort_if(Gate::denies('create_sale_returns'), 403);

        $validated = $request->validated();
        $sale = Sale::findOrFail((int) $validated['sale_id']);

        $saleReturn = $this->saleReturnService->createFromSale($sale, $validated, $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'sale_return_id' => $saleReturn->id,
                'reference' => $saleReturn->reference,
                'sale_id' => $saleReturn->sale_id,
                'total_refund' => (int) round($saleReturn->total_amount),
                'refund_method' => $saleReturn->refund_method,
                'cash_shift_id' => $saleReturn->cash_shift_id,
            ], 201);
        }

        toast('Đã lập phiếu trả hàng thành công!', 'success');

        if (Gate::allows('show_sale_returns')) {
            return redirect()->route('sale-returns.show', $saleReturn->id);
        }

        if (Gate::allows('access_sale_returns')) {
            return redirect()->route('sale-returns.index');
        }

        return redirect()->route('sale-returns.create', ['sale_id' => $sale->id]);
    }

    public function store(StoreSaleReturnRequest $request)
    {
        abort_if(Gate::denies('create_sale_returns'), 403);

        DB::transaction(function () use ($request) {
            $due_amount = $request->total_amount - $request->paid_amount;

            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            $sale_return = SaleReturn::create([
                'date' => $request->date,
                'customer_id' => $request->customer_id,
                'user_id' => auth()->id(),
                'customer_name' => Customer::findOrFail($request->customer_id)->customer_name,
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => $request->shipping_amount * 100,
                'paid_amount' => $request->paid_amount * 100,
                'total_amount' => $request->total_amount * 100,
                'due_amount' => $due_amount * 100,
                'status' => $request->status,
                'payment_status' => $payment_status,
                'payment_method' => $request->payment_method,
                'refund_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => Cart::instance('sale_return')->tax() * 100,
                'discount_amount' => Cart::instance('sale_return')->discount() * 100,
            ]);

            $unitService = app(ProductUnitService::class);
            $variantService = app(ProductVariantService::class);

            foreach (Cart::instance('sale_return')->content() as $cart_item) {
                $unitMeta = $unitService->resolveCartUnit((int) $cart_item->id, $cart_item->options);
                $variantMeta = $variantService->resolveCartVariant((int) $cart_item->id, $cart_item->options);
                $unitRatio = $unitMeta['unit_ratio'];

                SaleReturnDetail::create([
                    'sale_return_id' => $sale_return->id,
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
                    'sub_total' => $cart_item->options->sub_total * 100,
                    'product_discount_amount' => $cart_item->options->product_discount * 100,
                    'product_discount_type' => $cart_item->options->product_discount_type,
                    'product_tax_amount' => $cart_item->options->product_tax * 100,
                ]);

                if ($request->status == 'Completed') {
                    app(StockService::class)->move(
                        product: (int) $cart_item->id,
                        quantityDelta: ((int) $cart_item->qty) * $unitRatio,
                        type: StockMovement::TYPE_SALE_RETURN,
                        reference: $sale_return,
                        note: 'Nhập hàng khách trả ' . $sale_return->reference,
                        userId: auth()->id(),
                        variantId: $variantMeta['variant_id']
                    );
                }
            }

            Cart::instance('sale_return')->destroy();

            if ($sale_return->paid_amount > 0) {
                SaleReturnPayment::create([
                    'date' => $request->date,
                    'reference' => 'INV/'.$sale_return->reference,
                    'amount' => $sale_return->paid_amount,
                    'sale_return_id' => $sale_return->id,
                    'payment_method' => $request->payment_method
                ]);
            }
        });

        toast('Đã tạo phiếu trả hàng!', 'success');

        return redirect()->route('sale-returns.index');
    }

    public function show(SaleReturn $sale_return)
    {
        abort_if(Gate::denies('show_sale_returns'), 403);

        $sale_return->load(['saleReturnDetails', 'saleReturnPayments', 'sale', 'user']);
        $customer = $sale_return->customer_id ? Customer::find($sale_return->customer_id) : null;

        return view('salesreturn::show', compact('sale_return', 'customer'));
    }

    public function edit(SaleReturn $sale_return)
    {
        abort_if(Gate::denies('edit_sale_returns'), 403);

        $sale_return_details = $sale_return->saleReturnDetails;

        Cart::instance('sale_return')->destroy();

        $cart = Cart::instance('sale_return');

        foreach ($sale_return_details as $sale_return_detail) {
            $cart->add([
                'id'      => $sale_return_detail->product_id,
                'name'    => $sale_return_detail->product_name,
                'qty'     => $sale_return_detail->quantity,
                'price'   => $sale_return_detail->price,
                'weight'  => 1,
                'options' => [
                    'product_discount' => $sale_return_detail->product_discount_amount,
                    'product_discount_type' => $sale_return_detail->product_discount_type,
                    'sub_total'   => $sale_return_detail->sub_total,
                    'code'        => $sale_return_detail->product_code,
                    'stock'       => Product::findOrFail($sale_return_detail->product_id)->product_quantity,
                    'product_tax' => $sale_return_detail->product_tax_amount,
                    'unit_price'  => $sale_return_detail->unit_price
                ]
            ]);
        }

        return view('salesreturn::edit', compact('sale_return'));
    }

    public function update(UpdateSaleReturnRequest $request, SaleReturn $sale_return)
    {
        abort_if(Gate::denies('edit_sale_returns'), 403);

        DB::transaction(function () use ($request, $sale_return) {
            $due_amount = $request->total_amount - $request->paid_amount;

            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            foreach ($sale_return->saleReturnDetails as $sale_return_detail) {
                if ($sale_return->status == 'Completed') {
                    $prevRatio = max(1, (int) ($sale_return_detail->unit_ratio ?? 1));
                    app(StockService::class)->move(
                        product: (int) $sale_return_detail->product_id,
                        quantityDelta: -(((int) $sale_return_detail->quantity) * $prevRatio),
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: $sale_return,
                        note: 'Đảo nhập kho cũ khi cập nhật phiếu trả ' . $sale_return->reference,
                        userId: auth()->id(),
                        variantId: $sale_return_detail->variant_id ? (int) $sale_return_detail->variant_id : null
                    );
                }
                $sale_return_detail->delete();
            }

            $sale_return->update([
                'date' => $request->date,
                'reference' => $request->reference,
                'customer_id' => $request->customer_id,
                'customer_name' => Customer::findOrFail($request->customer_id)->customer_name,
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => $request->shipping_amount * 100,
                'paid_amount' => $request->paid_amount * 100,
                'total_amount' => $request->total_amount * 100,
                'due_amount' => $due_amount * 100,
                'status' => $request->status,
                'payment_status' => $payment_status,
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => Cart::instance('sale_return')->tax() * 100,
                'discount_amount' => Cart::instance('sale_return')->discount() * 100,
            ]);

            $unitService = app(ProductUnitService::class);
            $variantService = app(ProductVariantService::class);

            foreach (Cart::instance('sale_return')->content() as $cart_item) {
                $unitMeta = $unitService->resolveCartUnit((int) $cart_item->id, $cart_item->options);
                $variantMeta = $variantService->resolveCartVariant((int) $cart_item->id, $cart_item->options);
                $unitRatio = $unitMeta['unit_ratio'];

                SaleReturnDetail::create([
                    'sale_return_id' => $sale_return->id,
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
                    'sub_total' => $cart_item->options->sub_total * 100,
                    'product_discount_amount' => $cart_item->options->product_discount * 100,
                    'product_discount_type' => $cart_item->options->product_discount_type,
                    'product_tax_amount' => $cart_item->options->product_tax * 100,
                ]);

                if ($request->status == 'Completed') {
                    app(StockService::class)->move(
                        product: (int) $cart_item->id,
                        quantityDelta: ((int) $cart_item->qty) * $unitRatio,
                        type: StockMovement::TYPE_SALE_RETURN,
                        reference: $sale_return,
                        note: 'Nhập hàng khách trả (cập nhật) ' . $sale_return->reference,
                        userId: auth()->id(),
                        variantId: $variantMeta['variant_id']
                    );
                }
            }

            Cart::instance('sale_return')->destroy();
        });

        toast('Đã cập nhật phiếu trả hàng!', 'info');

        return redirect()->route('sale-returns.index');
    }

    public function destroy(SaleReturn $sale_return)
    {
        abort_if(Gate::denies('delete_sale_returns'), 403);

        $sale_return->delete();

        toast('Đã xóa phiếu trả hàng!', 'warning');

        return redirect()->route('sale-returns.index');
    }
}
