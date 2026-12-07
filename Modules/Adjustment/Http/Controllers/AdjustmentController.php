<?php

namespace Modules\Adjustment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Adjustment\DataTables\AdjustmentsDataTable;
use Modules\Adjustment\Entities\AdjustedProduct;
use Modules\Adjustment\Entities\Adjustment;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\StockService;

class AdjustmentController extends Controller
{
    public function __construct(
        private readonly StockService $stockService
    ) {
    }

    public function index(AdjustmentsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_adjustments'), 403);

        return $dataTable->render('adjustment::index');
    }

    public function create()
    {
        abort_if(Gate::denies('create_adjustments'), 403);

        return view('adjustment::create');
    }

    public function store(Request $request)
    {
        abort_if(Gate::denies('create_adjustments'), 403);

        $request->validate([
            'reference'   => 'required|string|max:255',
            'date'        => 'required|date',
            'note'        => 'nullable|string|max:1000',
            'product_ids' => 'required',
            'quantities'  => 'required',
            'types'       => 'required',
        ]);

        DB::transaction(function () use ($request) {
            $adjustment = Adjustment::create([
                'date' => $request->date,
                'note' => $request->note,
            ]);

            foreach ($request->product_ids as $key => $id) {
                $qty = (int) $request->quantities[$key];
                $adjType = (string) $request->types[$key];

                AdjustedProduct::create([
                    'adjustment_id' => $adjustment->id,
                    'product_id'    => $id,
                    'quantity'      => $qty,
                    'type'          => $adjType,
                ]);

                if ($adjType === 'add') {
                    $delta = $qty;
                } elseif ($adjType === 'sub') {
                    $delta = -$qty;
                } else {
                    continue;
                }

                $this->stockService->move(
                    product: (int) $id,
                    quantityDelta: $delta,
                    type: StockMovement::TYPE_ADJUSTMENT,
                    reference: $adjustment,
                    note: $request->note ?: ('Điều chỉnh kho ' . $adjustment->reference),
                    userId: auth()->id()
                );
            }
        });

        toast('Đã tạo phiếu điều chỉnh kho!', 'success');

        return redirect()->route('adjustments.index');
    }

    public function show(Adjustment $adjustment)
    {
        abort_if(Gate::denies('show_adjustments'), 403);

        return view('adjustment::show', compact('adjustment'));
    }

    public function edit(Adjustment $adjustment)
    {
        abort_if(Gate::denies('edit_adjustments'), 403);

        return view('adjustment::edit', compact('adjustment'));
    }

    public function update(Request $request, Adjustment $adjustment)
    {
        abort_if(Gate::denies('edit_adjustments'), 403);

        $request->validate([
            'reference'   => 'required|string|max:255',
            'date'        => 'required|date',
            'note'        => 'nullable|string|max:1000',
            'product_ids' => 'required',
            'quantities'  => 'required',
            'types'       => 'required',
        ]);

        DB::transaction(function () use ($request, $adjustment) {
            $adjustment->update([
                'reference' => $request->reference,
                'date'      => $request->date,
                'note'      => $request->note,
            ]);

            foreach ($adjustment->adjustedProducts as $adjustedProduct) {
                $revertDelta = $adjustedProduct->type === 'add'
                    ? -((int) $adjustedProduct->quantity)
                    : ($adjustedProduct->type === 'sub' ? (int) $adjustedProduct->quantity : 0);

                if ($revertDelta !== 0) {
                    $this->stockService->move(
                        product: (int) $adjustedProduct->product_id,
                        quantityDelta: $revertDelta,
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: $adjustment,
                        note: 'Đảo điều chỉnh cũ khi cập nhật ' . $adjustment->reference,
                        userId: auth()->id()
                    );
                }

                $adjustedProduct->delete();
            }

            foreach ($request->product_ids as $key => $id) {
                $qty = (int) $request->quantities[$key];
                $adjType = (string) $request->types[$key];

                AdjustedProduct::create([
                    'adjustment_id' => $adjustment->id,
                    'product_id'    => $id,
                    'quantity'      => $qty,
                    'type'          => $adjType,
                ]);

                if ($adjType === 'add') {
                    $delta = $qty;
                } elseif ($adjType === 'sub') {
                    $delta = -$qty;
                } else {
                    continue;
                }

                $this->stockService->move(
                    product: (int) $id,
                    quantityDelta: $delta,
                    type: StockMovement::TYPE_ADJUSTMENT,
                    reference: $adjustment,
                    note: $request->note ?: ('Điều chỉnh kho (cập nhật) ' . $adjustment->reference),
                    userId: auth()->id()
                );
            }
        });

        toast('Đã cập nhật phiếu điều chỉnh kho!', 'info');

        return redirect()->route('adjustments.index');
    }

    public function destroy(Adjustment $adjustment)
    {
        abort_if(Gate::denies('delete_adjustments'), 403);

        DB::transaction(function () use ($adjustment) {
            foreach ($adjustment->adjustedProducts as $adjustedProduct) {
                $revertDelta = $adjustedProduct->type === 'add'
                    ? -((int) $adjustedProduct->quantity)
                    : ($adjustedProduct->type === 'sub' ? (int) $adjustedProduct->quantity : 0);

                if ($revertDelta !== 0) {
                    $this->stockService->move(
                        product: (int) $adjustedProduct->product_id,
                        quantityDelta: $revertDelta,
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: null,
                        note: 'Hoàn điều chỉnh do xóa phiếu ' . $adjustment->reference,
                        userId: auth()->id()
                    );
                }

                $adjustedProduct->delete();
            }

            $adjustment->delete();
        });

        toast('Đã xóa phiếu điều chỉnh kho!', 'warning');

        return redirect()->route('adjustments.index');
    }
}
