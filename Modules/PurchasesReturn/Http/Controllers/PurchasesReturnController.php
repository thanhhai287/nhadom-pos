<?php

namespace Modules\PurchasesReturn\Http\Controllers;

use Modules\PurchasesReturn\DataTables\PurchaseReturnsDataTable;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\ProductUnitService;
use Modules\Product\Services\ProductVariantService;
use Modules\Product\Services\StockService;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnDetail;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\PurchasesReturn\Http\Requests\StorePurchaseReturnRequest;
use Modules\PurchasesReturn\Http\Requests\UpdatePurchaseReturnRequest;

class PurchasesReturnController extends Controller
{

    public function index(PurchaseReturnsDataTable $dataTable) {
        abort_if(Gate::denies('access_purchase_returns'), 403);

        return $dataTable->render('purchasesreturn::index');
    }


    public function create() {
        abort_if(Gate::denies('create_purchase_returns'), 403);

        Cart::instance('purchase_return')->destroy();

        return view('purchasesreturn::create');
    }


    public function store(StorePurchaseReturnRequest $request) {
        DB::transaction(function () use ($request) {
            $due_amount = $request->total_amount - $request->paid_amount;

            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            $purchase_return = PurchaseReturn::create([
                'date' => $request->date,
                'supplier_id' => $request->supplier_id,
                'supplier_name' => Supplier::findOrFail($request->supplier_id)->supplier_name,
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
                'tax_amount' => Cart::instance('purchase_return')->tax() * 100,
                'discount_amount' => Cart::instance('purchase_return')->discount() * 100,
            ]);

            $unitService = app(ProductUnitService::class);
            $variantService = app(ProductVariantService::class);

            foreach (Cart::instance('purchase_return')->content() as $cart_item) {
                $unitMeta = $unitService->resolveCartUnit((int) $cart_item->id, $cart_item->options);
                $variantMeta = $variantService->resolveCartVariant((int) $cart_item->id, $cart_item->options);
                $unitRatio = $unitMeta['unit_ratio'];

                PurchaseReturnDetail::create([
                    'purchase_return_id' => $purchase_return->id,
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

                if ($request->status == 'Shipped' || $request->status == 'Completed') {
                    app(StockService::class)->move(
                        product: (int) $cart_item->id,
                        quantityDelta: -(((int) $cart_item->qty) * $unitRatio),
                        type: StockMovement::TYPE_PURCHASE_RETURN,
                        reference: $purchase_return,
                        note: 'Xuất trả nhà cung cấp ' . $purchase_return->reference,
                        unitCostVnd: (int) round(((float) $cart_item->options->unit_price) / $unitRatio),
                        userId: auth()->id(),
                        variantId: $variantMeta['variant_id']
                    );
                }
            }

            Cart::instance('purchase_return')->destroy();

            if ($purchase_return->paid_amount > 0) {
                PurchaseReturnPayment::create([
                    'date'               => $request->date,
                    'reference'          => 'INV/' . $purchase_return->reference,
                    'amount'             => $purchase_return->paid_amount,
                    'purchase_return_id' => $purchase_return->id,
                    'payment_method'     => $request->payment_method
                ]);
            }
        });

        toast('Đã tạo phiếu trả hàng nhập!', 'success');

        return redirect()->route('purchase-returns.index');
    }


    public function show(PurchaseReturn $purchase_return) {
        abort_if(Gate::denies('show_purchase_returns'), 403);

        $supplier = Supplier::findOrFail($purchase_return->supplier_id);

        return view('purchasesreturn::show', compact('purchase_return', 'supplier'));
    }


    public function edit(PurchaseReturn $purchase_return) {
        abort_if(Gate::denies('edit_purchase_returns'), 403);

        $purchase_return_details = $purchase_return->purchaseReturnDetails;

        Cart::instance('purchase_return')->destroy();

        $cart = Cart::instance('purchase_return');

        foreach ($purchase_return_details as $purchase_return_detail) {
            $cart->add([
                'id'      => $purchase_return_detail->product_id,
                'name'    => $purchase_return_detail->product_name,
                'qty'     => $purchase_return_detail->quantity,
                'price'   => $purchase_return_detail->price,
                'weight'  => 1,
                'options' => [
                    'product_discount' => $purchase_return_detail->product_discount_amount,
                    'product_discount_type' => $purchase_return_detail->product_discount_type,
                    'sub_total'   => $purchase_return_detail->sub_total,
                    'code'        => $purchase_return_detail->product_code,
                    'stock'       => Product::findOrFail($purchase_return_detail->product_id)->product_quantity,
                    'product_tax' => $purchase_return_detail->product_tax_amount,
                    'unit_price'  => $purchase_return_detail->unit_price
                ]
            ]);
        }

        return view('purchasesreturn::edit', compact('purchase_return'));
    }


    public function update(UpdatePurchaseReturnRequest $request, PurchaseReturn $purchase_return) {
        DB::transaction(function () use ($request, $purchase_return) {
            $due_amount = $request->total_amount - $request->paid_amount;

            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            foreach ($purchase_return->purchaseReturnDetails as $purchase_return_detail) {
                if ($purchase_return->status == 'Shipped' || $purchase_return->status == 'Completed') {
                    $prevRatio = max(1, (int) ($purchase_return_detail->unit_ratio ?? 1));
                    app(StockService::class)->move(
                        product: (int) $purchase_return_detail->product_id,
                        quantityDelta: ((int) $purchase_return_detail->quantity) * $prevRatio,
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: $purchase_return,
                        note: 'Đảo xuất trả cũ khi cập nhật phiếu ' . $purchase_return->reference,
                        unitCostVnd: (int) round(((float) $purchase_return_detail->unit_price) / $prevRatio),
                        userId: auth()->id(),
                        variantId: $purchase_return_detail->variant_id ? (int) $purchase_return_detail->variant_id : null
                    );
                }
                $purchase_return_detail->delete();
            }

            $purchase_return->update([
                'date' => $request->date,
                'reference' => $request->reference,
                'supplier_id' => $request->supplier_id,
                'supplier_name' => Supplier::findOrFail($request->supplier_id)->supplier_name,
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
                'tax_amount' => Cart::instance('purchase_return')->tax() * 100,
                'discount_amount' => Cart::instance('purchase_return')->discount() * 100,
            ]);

            $unitService = app(ProductUnitService::class);
            $variantService = app(ProductVariantService::class);

            foreach (Cart::instance('purchase_return')->content() as $cart_item) {
                $unitMeta = $unitService->resolveCartUnit((int) $cart_item->id, $cart_item->options);
                $variantMeta = $variantService->resolveCartVariant((int) $cart_item->id, $cart_item->options);
                $unitRatio = $unitMeta['unit_ratio'];

                PurchaseReturnDetail::create([
                    'purchase_return_id' => $purchase_return->id,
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

                if ($request->status == 'Shipped' || $request->status == 'Completed') {
                    app(StockService::class)->move(
                        product: (int) $cart_item->id,
                        quantityDelta: -(((int) $cart_item->qty) * $unitRatio),
                        type: StockMovement::TYPE_PURCHASE_RETURN,
                        reference: $purchase_return,
                        note: 'Xuất trả nhà cung cấp (cập nhật) ' . $purchase_return->reference,
                        unitCostVnd: (int) round(((float) $cart_item->options->unit_price) / $unitRatio),
                        userId: auth()->id(),
                        variantId: $variantMeta['variant_id']
                    );
                }
            }

            Cart::instance('purchase_return')->destroy();
        });

        toast('Đã cập nhật phiếu trả hàng nhập!', 'info');

        return redirect()->route('purchase-returns.index');
    }


    public function destroy(PurchaseReturn $purchase_return) {
        abort_if(Gate::denies('delete_purchase_returns'), 403);

        $purchase_return->delete();

        toast('Đã xóa phiếu trả hàng nhập!', 'warning');

        return redirect()->route('purchase-returns.index');
    }
}
