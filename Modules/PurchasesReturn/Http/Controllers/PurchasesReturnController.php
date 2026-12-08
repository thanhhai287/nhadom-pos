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
        abort_if(Gate::denies('create_purchase_returns'), 403);

        DB::transaction(function () use ($request) {
            [$totalCents, $paidCents, $dueCents, $payment_status] = $this->resolveServerTotals($request);

            $purchase_return = PurchaseReturn::create([
                'date' => $request->date,
                'supplier_id' => $request->supplier_id,
                'supplier_name' => Supplier::findOrFail($request->supplier_id)->supplier_name,
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => (int) round(((float) $request->shipping_amount) * 100),
                'paid_amount' => $paidCents,
                'total_amount' => $totalCents,
                'due_amount' => $dueCents,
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
                        enforceStockCheck: true,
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
                    'unit'        => $purchase_return_detail->unit_name,
                    'product_unit_id' => $purchase_return_detail->product_unit_id,
                    'unit_name'   => $purchase_return_detail->unit_name,
                    'unit_ratio'  => max(1, (int) ($purchase_return_detail->unit_ratio ?? 1)),
                    'variant_id'  => $purchase_return_detail->variant_id,
                    'variant_label' => $purchase_return_detail->variant_label,
                    'product_tax' => $purchase_return_detail->product_tax_amount,
                    'unit_price'  => $purchase_return_detail->unit_price
                ]
            ]);
        }

        return view('purchasesreturn::edit', compact('purchase_return'));
    }


    public function update(UpdatePurchaseReturnRequest $request, PurchaseReturn $purchase_return) {
        abort_if(Gate::denies('edit_purchase_returns'), 403);

        DB::transaction(function () use ($request, $purchase_return) {
            $purchase_return = PurchaseReturn::query()->whereKey($purchase_return->id)->lockForUpdate()->firstOrFail();
            [$totalCents, $paidCents, $dueCents, $payment_status] = $this->resolveServerTotals($request);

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
                'shipping_amount' => (int) round(((float) $request->shipping_amount) * 100),
                'paid_amount' => $paidCents,
                'total_amount' => $totalCents,
                'due_amount' => $dueCents,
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
                        enforceStockCheck: true,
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

        DB::transaction(function () use ($purchase_return) {
            /** @var PurchaseReturn $locked */
            $locked = PurchaseReturn::query()->whereKey($purchase_return->id)->lockForUpdate()->firstOrFail();

            // Goods of a shipped/completed return left the stock: put them back before deleting the document.
            if ($locked->status === 'Shipped' || $locked->status === 'Completed') {
                foreach ($locked->purchaseReturnDetails as $detail) {
                    if ($detail->product_id === null) {
                        continue;
                    }

                    $ratio = max(1, (int) ($detail->unit_ratio ?? 1));
                    app(StockService::class)->move(
                        product: (int) $detail->product_id,
                        quantityDelta: ((int) $detail->quantity) * $ratio,
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: $locked,
                        note: 'Nhập lại kho do xóa phiếu trả hàng nhập ' . $locked->reference,
                        unitCostVnd: (int) round(((float) $detail->unit_price) / $ratio),
                        userId: auth()->id(),
                        variantId: $detail->variant_id ? (int) $detail->variant_id : null
                    );
                }
            }

            $locked->delete();
        });

        toast('Đã xóa phiếu trả hàng nhập!', 'warning');

        return redirect()->route('purchase-returns.index');
    }

    /**
     * Totals are computed on the server from the session cart (+ shipping); the client-posted
     * total_amount is ignored. Paid must be between 0 and the total.
     *
     * @return array{0: int, 1: int, 2: int, 3: string} [total ×100, paid ×100, due ×100, payment_status]
     */
    private function resolveServerTotals($request): array
    {
        $cartTotal = (float) Cart::instance('purchase_return')->total(2, '.', '');
        $shipping = max(0, (float) $request->shipping_amount);
        $totalCents = (int) round(($cartTotal + $shipping) * 100);
        $paidCents = (int) round(((float) $request->paid_amount) * 100);

        if ($paidCents < 0 || $paidCents > $totalCents) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'paid_amount' => [sprintf(
                    'Số tiền đã trả phải từ 0 đến tổng tiền phiếu (%s ₫).',
                    number_format($totalCents / 100, 0, ',', '.')
                )],
            ]);
        }

        $dueCents = $totalCents - $paidCents;
        if ($dueCents <= 0) {
            $status = 'Paid';
        } elseif ($paidCents > 0) {
            $status = 'Partial';
        } else {
            $status = 'Unpaid';
        }

        return [$totalCents, $paidCents, $dueCents, $status];
    }
}
