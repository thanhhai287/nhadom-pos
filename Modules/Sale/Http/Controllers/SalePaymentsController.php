<?php

namespace Modules\Sale\Http\Controllers;

use Modules\Sale\DataTables\SalePaymentsDataTable;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Sale\Services\CashShiftService;

class SalePaymentsController extends Controller
{

    public function index($sale_id, SalePaymentsDataTable $dataTable) {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $sale = Sale::findOrFail($sale_id);

        return $dataTable->render('sale::payments.index', compact('sale'));
    }


    public function create($sale_id) {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $sale = Sale::findOrFail($sale_id);

        return view('sale::payments.create', compact('sale'));
    }


    public function store(Request $request) {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $validated = $request->validate($this->paymentRules(), $this->paymentMessages());
        $amountVnd = (int) round((float) $validated['amount']);

        DB::transaction(function () use ($validated, $amountVnd, $request) {
            /** @var Sale $sale */
            $sale = Sale::query()->whereKey((int) $validated['sale_id'])->lockForUpdate()->firstOrFail();

            if ((string) $sale->status === Sale::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'sale_id' => ['Không thể ghi nhận thanh toán cho đơn bán hàng đã hủy.'],
                ]);
            }

            $dueVnd = $this->rawVnd($sale, 'due_amount');
            if ($amountVnd > $dueVnd) {
                throw ValidationException::withMessages([
                    'amount' => [sprintf(
                        'Số tiền thu (%s ₫) vượt quá số tiền còn nợ của đơn (%s ₫).',
                        number_format($amountVnd, 0, ',', '.'),
                        number_format(max(0, $dueVnd), 0, ',', '.')
                    )],
                ]);
            }

            $payment = new SalePayment([
                'date' => $validated['date'],
                'reference' => $validated['reference'],
                'amount' => $amountVnd, // SalePayment mutator multiplies by 100
                'note' => $validated['note'] ?? null,
                'sale_id' => $sale->id,
                'payment_method' => $validated['payment_method'],
            ]);
            // A late payment belongs to the collector's CURRENT open shift (or no shift), never to
            // the original sale's (possibly closed) shift. 0 = explicitly no shift.
            $openShift = app(CashShiftService::class)->getOpenShiftForUser($request->user());
            $payment->cashbookShiftId = $openShift?->id ?? 0;
            $payment->save();

            $this->applyPaymentDelta($sale, $amountVnd);
        });

        toast('Đã ghi nhận thanh toán đơn bán hàng!', 'success');

        return redirect()->route('sales.index');
    }


    public function edit($sale_id, SalePayment $salePayment) {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $sale = Sale::findOrFail($sale_id);

        return view('sale::payments.edit', compact('salePayment', 'sale'));
    }


    public function update(Request $request, SalePayment $salePayment) {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $validated = $request->validate($this->paymentRules(), $this->paymentMessages());
        $amountVnd = (int) round((float) $validated['amount']);

        DB::transaction(function () use ($validated, $amountVnd, $salePayment, $request) {
            /** @var Sale $sale */
            $sale = Sale::query()->whereKey($salePayment->sale_id)->lockForUpdate()->firstOrFail();
            /** @var SalePayment|null $lockedPayment */
            $lockedPayment = SalePayment::query()->whereKey($salePayment->id)->lockForUpdate()->first();
            if ($lockedPayment === null) {
                throw ValidationException::withMessages([
                    'amount' => ['Khoản thanh toán này không còn tồn tại.'],
                ]);
            }

            $this->assertNotPointsPayment($lockedPayment, 'sửa');
            $this->assertSaleHasNoReturns($sale, 'sửa');

            $oldAmountVnd = (int) round(((int) $lockedPayment->getRawOriginal('amount')) / 100);
            $maxAllowedVnd = max(0, $this->rawVnd($sale, 'due_amount')) + $oldAmountVnd;
            if ($amountVnd > $maxAllowedVnd) {
                throw ValidationException::withMessages([
                    'amount' => [sprintf(
                        'Số tiền thu (%s ₫) vượt quá số tiền còn nợ của đơn (tối đa %s ₫).',
                        number_format($amountVnd, 0, ',', '.'),
                        number_format($maxAllowedVnd, 0, ',', '.')
                    )],
                ]);
            }

            // Keep the cash voucher in the shift it was originally recorded in.
            $lockedPayment->cashbookShiftId = $this->currentVoucherShiftId($lockedPayment, $request);

            $lockedPayment->update([
                'date' => $validated['date'],
                'reference' => $validated['reference'],
                'amount' => $amountVnd,
                'note' => $validated['note'] ?? null,
                'payment_method' => $validated['payment_method'],
            ]);

            $this->applyPaymentDelta($sale, $amountVnd - $oldAmountVnd);
        });

        toast('Đã cập nhật thanh toán đơn bán hàng!', 'info');

        return redirect()->route('sales.index');
    }


    public function destroy(SalePayment $salePayment) {
        abort_if(Gate::denies('access_sale_payments'), 403);

        DB::transaction(function () use ($salePayment) {
            /** @var Sale|null $sale */
            $sale = Sale::query()->whereKey($salePayment->sale_id)->lockForUpdate()->first();
            /** @var SalePayment|null $lockedPayment */
            $lockedPayment = SalePayment::query()->whereKey($salePayment->id)->lockForUpdate()->first();
            if ($lockedPayment === null) {
                return;
            }

            $this->assertNotPointsPayment($lockedPayment, 'xóa');
            if ($sale !== null) {
                $this->assertSaleHasNoReturns($sale, 'xóa');
            }

            $amountVnd = (int) round(((int) $lockedPayment->getRawOriginal('amount')) / 100);

            // `deleted` hook voids the linked cash voucher (CashbookPaymentSyncService).
            $lockedPayment->delete();

            if ($sale !== null) {
                $this->applyPaymentDelta($sale, -$amountVnd);
            }
        });

        toast('Đã xóa thanh toán đơn bán hàng!', 'warning');

        return redirect()->route('sales.index');
    }

    /**
     * Apply a signed net-collected delta (VND) to a LOCKED sale and recompute paid / due / status.
     * Invariant kept: due = total - (paid - change).
     */
    private function applyPaymentDelta(Sale $lockedSale, int $deltaVnd): void
    {
        $totalVnd = $this->rawVnd($lockedSale, 'total_amount');
        $paidVnd = $this->rawVnd($lockedSale, 'paid_amount');
        $dueVnd = $this->rawVnd($lockedSale, 'due_amount');
        $changeVnd = $this->rawVnd($lockedSale, 'change_amount');

        $newPaidVnd = max(0, $paidVnd + $deltaVnd);
        $newDueVnd = min(max(0, $totalVnd), max(0, $dueVnd - $deltaVnd));

        if ($newDueVnd <= 0) {
            $paymentStatus = 'Paid';
        } elseif (($newPaidVnd - $changeVnd) <= 0) {
            $paymentStatus = 'Unpaid';
        } else {
            $paymentStatus = 'Partial';
        }

        $lockedSale->update([
            'paid_amount' => $newPaidVnd * 100,
            'due_amount' => $newDueVnd * 100,
            'payment_status' => $paymentStatus,
        ]);
    }

    private function rawVnd(Sale $sale, string $column): int
    {
        return (int) round(((int) ($sale->getAttributes()[$column] ?? 0)) / 100);
    }

    private function assertNotPointsPayment(SalePayment $payment, string $action): void
    {
        if (in_array(strtolower(trim((string) $payment->payment_method)), ['points', 'loyalty_points'], true)) {
            throw ValidationException::withMessages([
                'payment_method' => [sprintf(
                    'Không thể %s khoản thanh toán bằng điểm tích lũy tại đây (điểm của khách sẽ bị sai lệch).',
                    $action
                )],
            ]);
        }
    }

    /**
     * Once a sale has returns, its due/refund split was settled against the payments recorded at that
     * time (SaleReturnService refund waterfall). Editing or deleting those payments afterwards would
     * recompute due against the gross total and ignore the returned value, so it is refused.
     */
    private function assertSaleHasNoReturns(Sale $sale, string $action): void
    {
        if (Schema::hasTable('sale_returns') && DB::table('sale_returns')->where('sale_id', $sale->id)->exists()) {
            throw ValidationException::withMessages([
                'amount' => [sprintf(
                    'Không thể %s khoản thanh toán của đơn đã có phiếu trả hàng (công nợ và tiền hoàn đã được quyết toán theo các khoản thanh toán này).',
                    $action
                )],
            ]);
        }
    }

    private function currentVoucherShiftId(SalePayment $payment, Request $request): int
    {
        if (Schema::hasTable('cash_vouchers')) {
            $voucher = CashVoucher::query()
                ->where('reference_type', $payment->getMorphClass())
                ->where('reference_id', $payment->id)
                ->latest('id')
                ->first();

            if ($voucher !== null) {
                return (int) ($voucher->cash_shift_id ?? 0);
            }
        }

        return (int) (app(CashShiftService::class)->getOpenShiftForUser($request->user())?->id ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentRules(): array
    {
        return [
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0|max:100000000000',
            'note' => 'nullable|string|max:1000',
            'sale_id' => 'required|integer|exists:sales,id',
            // Points can only be redeemed through POS checkout (it updates the customer's balance).
            'payment_method' => 'required|string|max:255|not_in:Points,points,loyalty_points',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function paymentMessages(): array
    {
        return [
            'amount.gt' => 'Số tiền thu phải lớn hơn 0.',
            'amount.max' => 'Số tiền thu vượt quá giới hạn cho phép.',
            'amount.numeric' => 'Số tiền thu không hợp lệ.',
            'sale_id.exists' => 'Đơn bán hàng không tồn tại.',
            'payment_method.not_in' => 'Không thể ghi nhận thanh toán bằng điểm tích lũy tại đây.',
        ];
    }
}
