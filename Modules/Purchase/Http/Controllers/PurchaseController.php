<?php

namespace Modules\Purchase\Http\Controllers;

use Modules\Purchase\DataTables\PurchaseDataTable;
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
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchaseDetail;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\Purchase\Http\Requests\StorePurchaseRequest;
use Modules\Purchase\Http\Requests\UpdatePurchaseRequest;

class PurchaseController extends Controller
{

    public function index(PurchaseDataTable $dataTable) {
        abort_if(Gate::denies('access_purchases'), 403);

        return $dataTable->render('purchase::index');
    }


    public function create() {
        abort_if(Gate::denies('create_purchases'), 403);

        Cart::instance('purchase')->destroy();

        return view('purchase::create');
    }


    public function store(StorePurchaseRequest $request) {
        abort_if(Gate::denies('create_purchases'), 403);

        DB::transaction(function () use ($request) {
            [$totalCents, $paidCents, $dueCents, $payment_status] = $this->resolveServerTotals($request);

            $purchase = Purchase::create([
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
                'tax_amount' => Cart::instance('purchase')->tax() * 100,
                'discount_amount' => Cart::instance('purchase')->discount() * 100,
            ]);

            $unitService = app(ProductUnitService::class);
            $variantService = app(ProductVariantService::class);

            foreach (Cart::instance('purchase')->content() as $cart_item) {
                $unitMeta = $unitService->resolveCartUnit((int) $cart_item->id, $cart_item->options);
                $variantMeta = $variantService->resolveCartVariant((int) $cart_item->id, $cart_item->options);
                $unitRatio = $unitMeta['unit_ratio'];

                PurchaseDetail::create([
                    'purchase_id' => $purchase->id,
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
                    $baseQty = ((int) $cart_item->qty) * $unitRatio;
                    $baseUnitCostVnd = (int) round(((float) $cart_item->options->unit_price) / $unitRatio);
                    $varNote = $variantMeta['variant_label'] ? ' [' . $variantMeta['variant_label'] . ']' : '';
                    $unitNote = $unitRatio > 1
                        ? sprintf(' (%d %s x%d)', (int) $cart_item->qty, $unitMeta['unit_name'], $unitRatio)
                        : sprintf(' (%d %s)', (int) $cart_item->qty, $unitMeta['unit_name']);
                    $extraNote = $request->filled('note') ? ' — ' . trim((string) $request->note) : '';

                    app(\Modules\Product\Services\CostingService::class)->applyPurchaseReceiptBeforeStockMove(
                        product: (int) $cart_item->id,
                        receivedBaseQty: $baseQty,
                        receivedBaseUnitCostVnd: $baseUnitCostVnd,
                        variantId: $variantMeta['variant_id']
                    );

                    app(StockService::class)->move(
                        product: (int) $cart_item->id,
                        quantityDelta: $baseQty,
                        type: StockMovement::TYPE_PURCHASE,
                        reference: $purchase,
                        note: 'Nhập kho theo phiếu ' . $purchase->reference . $varNote . $unitNote . $extraNote,
                        unitCostVnd: $baseUnitCostVnd,
                        userId: auth()->id(),
                        variantId: $variantMeta['variant_id']
                    );
                }
            }

            Cart::instance('purchase')->destroy();

            if ($purchase->paid_amount > 0) {
                PurchasePayment::create([
                    'date' => $request->date,
                    'reference' => 'INV/'.$purchase->reference,
                    'amount' => $purchase->paid_amount,
                    'purchase_id' => $purchase->id,
                    'payment_method' => $request->payment_method
                ]);
            }
        });

        toast('Đã tạo phiếu nhập hàng thành công!', 'success');

        return redirect()->route('purchases.index');
    }


    public function show(Purchase $purchase) {
        abort_if(Gate::denies('show_purchases'), 403);

        $supplier = Supplier::findOrFail($purchase->supplier_id);

        return view('purchase::show', compact('purchase', 'supplier'));
    }


    public function edit(Purchase $purchase) {
        abort_if(Gate::denies('edit_purchases'), 403);

        $purchase_details = $purchase->purchaseDetails;

        Cart::instance('purchase')->destroy();

        $cart = Cart::instance('purchase');

        foreach ($purchase_details as $purchase_detail) {
            $cart->add([
                'id'      => $purchase_detail->product_id,
                'name'    => $purchase_detail->product_name,
                'qty'     => $purchase_detail->quantity,
                'price'   => $purchase_detail->price,
                'weight'  => 1,
                'options' => [
                    'product_discount' => $purchase_detail->product_discount_amount,
                    'product_discount_type' => $purchase_detail->product_discount_type,
                    'sub_total'   => $purchase_detail->sub_total,
                    'code'        => $purchase_detail->product_code,
                    'stock'       => Product::findOrFail($purchase_detail->product_id)->product_quantity,
                    'unit'        => $purchase_detail->unit_name,
                    'product_unit_id' => $purchase_detail->product_unit_id,
                    'unit_name'   => $purchase_detail->unit_name,
                    'unit_ratio'  => max(1, (int) ($purchase_detail->unit_ratio ?? 1)),
                    'variant_id'  => $purchase_detail->variant_id,
                    'variant_label' => $purchase_detail->variant_label,
                    'product_tax' => $purchase_detail->product_tax_amount,
                    'unit_price'  => $purchase_detail->unit_price
                ]
            ]);
        }

        return view('purchase::edit', compact('purchase'));
    }


    public function update(UpdatePurchaseRequest $request, Purchase $purchase) {
        abort_if(Gate::denies('edit_purchases'), 403);

        DB::transaction(function () use ($request, $purchase) {
            $purchase = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            [$totalCents, $paidCents, $dueCents, $payment_status] = $this->resolveServerTotals($request);

            foreach ($purchase->purchaseDetails as $purchase_detail) {
                if ($purchase->status == 'Completed') {
                    $prevRatio = max(1, (int) ($purchase_detail->unit_ratio ?? 1));
                    $prevBaseQty = ((int) $purchase_detail->quantity) * $prevRatio;
                    $prevVariantId = $purchase_detail->variant_id ? (int) $purchase_detail->variant_id : null;

                    // Undo this receipt's effect on the weighted-average cost before the edited lines are re-applied.
                    app(\Modules\Product\Services\CostingService::class)->reversePurchaseReceiptBeforeStockMove(
                        product: (int) $purchase_detail->product_id,
                        removedBaseQty: $prevBaseQty,
                        removedBaseUnitCostVnd: (int) round(((float) $purchase_detail->unit_price) / $prevRatio),
                        variantId: $prevVariantId
                    );

                    app(StockService::class)->move(
                        product: (int) $purchase_detail->product_id,
                        quantityDelta: -$prevBaseQty,
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: $purchase,
                        note: 'Đảo nhập kho cũ khi cập nhật phiếu nhập ' . $purchase->reference,
                        unitCostVnd: (int) round(((float) $purchase_detail->unit_price) / $prevRatio),
                        userId: auth()->id(),
                        enforceStockCheck: true,
                        variantId: $prevVariantId
                    );
                }
                $purchase_detail->delete();
            }

            $purchase->update([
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
                'tax_amount' => Cart::instance('purchase')->tax() * 100,
                'discount_amount' => Cart::instance('purchase')->discount() * 100,
            ]);

            $unitService = app(ProductUnitService::class);
            $variantService = app(ProductVariantService::class);

            foreach (Cart::instance('purchase')->content() as $cart_item) {
                $unitMeta = $unitService->resolveCartUnit((int) $cart_item->id, $cart_item->options);
                $variantMeta = $variantService->resolveCartVariant((int) $cart_item->id, $cart_item->options);
                $unitRatio = $unitMeta['unit_ratio'];

                PurchaseDetail::create([
                    'purchase_id' => $purchase->id,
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
                    $baseQty = ((int) $cart_item->qty) * $unitRatio;
                    $baseUnitCostVnd = (int) round(((float) $cart_item->options->unit_price) / $unitRatio);

                    app(\Modules\Product\Services\CostingService::class)->applyPurchaseReceiptBeforeStockMove(
                        product: (int) $cart_item->id,
                        receivedBaseQty: $baseQty,
                        receivedBaseUnitCostVnd: $baseUnitCostVnd,
                        variantId: $variantMeta['variant_id']
                    );

                    app(StockService::class)->move(
                        product: (int) $cart_item->id,
                        quantityDelta: $baseQty,
                        type: StockMovement::TYPE_PURCHASE,
                        reference: $purchase,
                        note: 'Nhập kho (cập nhật) phiếu ' . $purchase->reference,
                        unitCostVnd: $baseUnitCostVnd,
                        userId: auth()->id(),
                        variantId: $variantMeta['variant_id']
                    );
                }
            }

            Cart::instance('purchase')->destroy();
        });

        toast('Đã cập nhật phiếu nhập hàng!', 'info');

        return redirect()->route('purchases.index');
    }


    public function destroy(Purchase $purchase) {
        abort_if(Gate::denies('delete_purchases'), 403);

        try {
            DB::transaction(function () use ($purchase) {
                /** @var Purchase $locked */
                $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

                // A completed purchase put goods into stock and into the average cost: take them back out first.
                // Refused when that would make stock negative while negative stock is not allowed.
                if ($locked->status === 'Completed') {
                    foreach ($locked->purchaseDetails as $detail) {
                        if ($detail->product_id === null) {
                            continue;
                        }

                        $ratio = max(1, (int) ($detail->unit_ratio ?? 1));
                        $baseQty = ((int) $detail->quantity) * $ratio;
                        $baseUnitCostVnd = (int) round(((float) $detail->unit_price) / $ratio);
                        $variantId = $detail->variant_id ? (int) $detail->variant_id : null;

                        app(\Modules\Product\Services\CostingService::class)->reversePurchaseReceiptBeforeStockMove(
                            product: (int) $detail->product_id,
                            removedBaseQty: $baseQty,
                            removedBaseUnitCostVnd: $baseUnitCostVnd,
                            variantId: $variantId
                        );

                        app(StockService::class)->move(
                            product: (int) $detail->product_id,
                            quantityDelta: -$baseQty,
                            type: StockMovement::TYPE_ADJUSTMENT,
                            reference: $locked,
                            note: 'Hoàn nhập kho do xóa phiếu nhập ' . $locked->reference,
                            unitCostVnd: $baseUnitCostVnd,
                            userId: auth()->id(),
                            enforceStockCheck: true,
                            variantId: $variantId
                        );
                    }
                }

                $locked->delete();
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            toast('Không thể xóa phiếu nhập: ' . collect($e->errors())->flatten()->first(), 'error');

            return redirect()->route('purchases.index');
        }

        toast('Đã xóa phiếu nhập hàng!', 'warning');

        return redirect()->route('purchases.index');
    }

    /**
     * Totals are computed on the server from the session cart (+ shipping); the client-posted
     * total_amount is ignored. Paid must be between 0 and the total.
     *
     * @return array{0: int, 1: int, 2: int, 3: string} [total ×100, paid ×100, due ×100, payment_status]
     */
    private function resolveServerTotals($request): array
    {
        $cartTotal = (float) Cart::instance('purchase')->total(2, '.', '');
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
