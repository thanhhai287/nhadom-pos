<?php

namespace Modules\SalesReturn\Http\Controllers;

use Modules\SalesReturn\DataTables\SaleReturnPaymentsDataTable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class SaleReturnPaymentsController extends Controller
{

    public function index($sale_return_id, SaleReturnPaymentsDataTable $dataTable) {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $sale_return = SaleReturn::findOrFail($sale_return_id);

        return $dataTable->render('salesreturn::payments.index', compact('sale_return'));
    }


    public function create($sale_return_id) {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $sale_return = SaleReturn::findOrFail($sale_return_id);

        return view('salesreturn::payments.create', compact('sale_return'));
    }


    public function store(Request $request) {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:1000',
            'sale_return_id' => 'required|integer|exists:sale_returns,id',
            'payment_method' => 'required|string|max:255'
        ]);

        DB::transaction(function () use ($request) {
            /** @var SaleReturn $sale_return */
            $sale_return = SaleReturn::query()->whereKey((int) $request->sale_return_id)->lockForUpdate()->firstOrFail();

            if ($sale_return->sale_id !== null) {
                throw ValidationException::withMessages([
                    'amount' => ['Phiếu trả hàng theo hóa đơn đã được hệ thống tự tính và hoàn tiền, không thể thêm/sửa/xóa khoản hoàn thủ công.'],
                ]);
            }

            $amountVnd = (int) round((float) $request->amount);
            $dueVnd = (int) round($sale_return->due_amount);
            if ($amountVnd > $dueVnd) {
                throw ValidationException::withMessages([
                    'amount' => [sprintf(
                        'Số tiền hoàn (%s ₫) vượt quá số còn phải hoàn của phiếu trả (%s ₫).',
                        number_format($amountVnd, 0, ',', '.'),
                        number_format(max(0, $dueVnd), 0, ',', '.')
                    )],
                ]);
            }

            SaleReturnPayment::create([
                'date' => $request->date,
                'reference' => $request->reference,
                'amount' => $amountVnd,
                'note' => $request->note,
                'sale_return_id' => $sale_return->id,
                'payment_method' => $request->payment_method
            ]);

            $this->syncReturnPaymentTotals($sale_return);
        });

        toast('Đã ghi nhận hoàn tiền trả hàng bán!', 'success');

        return redirect()->route('sale-returns.index');
    }


    public function edit($sale_return_id, SaleReturnPayment $saleReturnPayment) {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $sale_return = SaleReturn::findOrFail($sale_return_id);

        return view('salesreturn::payments.edit', compact('saleReturnPayment', 'sale_return'));
    }


    public function update(Request $request, SaleReturnPayment $saleReturnPayment) {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:1000',
            'payment_method' => 'required|string|max:255'
        ]);

        DB::transaction(function () use ($request, $saleReturnPayment) {
            /** @var SaleReturn $sale_return */
            $sale_return = SaleReturn::query()->whereKey($saleReturnPayment->sale_return_id)->lockForUpdate()->firstOrFail();

            if ($sale_return->sale_id !== null) {
                throw ValidationException::withMessages([
                    'amount' => ['Phiếu trả hàng theo hóa đơn đã được hệ thống tự tính và hoàn tiền, không thể thêm/sửa/xóa khoản hoàn thủ công.'],
                ]);
            }

            $amountVnd = (int) round((float) $request->amount);
            $maxVnd = (int) round($sale_return->due_amount) + (int) round($saleReturnPayment->amount);
            if ($amountVnd > $maxVnd) {
                throw ValidationException::withMessages([
                    'amount' => [sprintf(
                        'Số tiền hoàn (%s ₫) vượt quá số còn phải hoàn của phiếu trả (%s ₫).',
                        number_format($amountVnd, 0, ',', '.'),
                        number_format(max(0, $maxVnd), 0, ',', '.')
                    )],
                ]);
            }

            $saleReturnPayment->update([
                'date' => $request->date,
                'reference' => $request->reference,
                'amount' => $amountVnd,
                'note' => $request->note,
                'payment_method' => $request->payment_method
            ]);

            $this->syncReturnPaymentTotals($sale_return);
        });

        toast('Đã cập nhật hoàn tiền trả hàng bán!', 'info');

        return redirect()->route('sale-returns.index');
    }


    public function destroy(SaleReturnPayment $saleReturnPayment) {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        DB::transaction(function () use ($saleReturnPayment) {
            /** @var SaleReturn|null $sale_return */
            $sale_return = SaleReturn::query()->whereKey($saleReturnPayment->sale_return_id)->lockForUpdate()->first();

            if ($sale_return !== null && $sale_return->sale_id !== null) {
                throw ValidationException::withMessages([
                    'amount' => ['Phiếu trả hàng theo hóa đơn đã được hệ thống tự tính và hoàn tiền, không thể thêm/sửa/xóa khoản hoàn thủ công.'],
                ]);
            }

            $saleReturnPayment->delete();

            if ($sale_return !== null) {
                $this->syncReturnPaymentTotals($sale_return);
            }
        });

        toast('Đã xóa khoản hoàn tiền trả hàng bán!', 'warning');

        return redirect()->route('sale-returns.index');
    }
    /**
     * Recompute paid/due/payment_status of a legacy (non invoice-linked) sale return from its payments.
     * Invoice-linked returns are settled only by SaleReturnService and are rejected before reaching here.
     */
    private function syncReturnPaymentTotals(SaleReturn $saleReturn): void
    {
        $totalCents = (int) $saleReturn->getRawOriginal('total_amount');
        $paymentsCents = (int) SaleReturnPayment::query()
            ->where('sale_return_id', $saleReturn->id)
            ->sum('amount');
        $nonCashSettledCents = (int) ($saleReturn->getRawOriginal('due_reduction_amount') ?? 0)
            + (int) ($saleReturn->getRawOriginal('points_restored_amount') ?? 0);

        $paidCents = $paymentsCents + $nonCashSettledCents;
        $dueCents = max(0, $totalCents - $paidCents);

        if ($dueCents <= 0) {
            $paymentStatus = 'Paid';
        } elseif ($paidCents > 0) {
            $paymentStatus = 'Partial';
        } else {
            $paymentStatus = 'Unpaid';
        }

        $saleReturn->update([
            'paid_amount' => $paidCents,
            'due_amount' => $dueCents,
            'payment_status' => $paymentStatus,
        ]);
    }
}
