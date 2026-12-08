<?php

namespace Modules\Sale\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Sale\Entities\CashShift;

class CashShiftService
{
    public function getOpenShiftForUser(User $user): ?CashShift
    {
        return CashShift::query()
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->latest('id')
            ->first();
    }

    /**
     * The user's shift that was open at the given moment (used to attribute offline-synced sales).
     */
    public function findShiftOpenAt(User $user, \DateTimeInterface $moment): ?CashShift
    {
        $at = \Illuminate\Support\Carbon::instance($moment)
            ->setTimezone((string) config('app.timezone', 'Asia/Ho_Chi_Minh'))
            ->format('Y-m-d H:i:s');

        // Only a shift that is STILL OPEN may receive a back-dated offline sale: a closed shift has
        // already been counted and reported (expected vs. counted cash), so it must stay immutable.
        // Otherwise the caller falls back to the user's current open shift.
        return CashShift::query()
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->whereNull('closed_at')
            ->where('opened_at', '<=', $at)
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->first();
    }

    public function openShift(User $user, int $openingCashVnd, ?string $note = null): CashShift
    {
        if ($openingCashVnd < 0) {
            throw ValidationException::withMessages([
                'opening_cash' => ['Tiền mặt đầu ca không được nhỏ hơn 0.'],
            ]);
        }

        return DB::transaction(function () use ($user, $openingCashVnd, $note) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $existingOpen = CashShift::query()
                ->where('user_id', $user->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($existingOpen !== null) {
                throw ValidationException::withMessages([
                    'shift' => ['Bạn đang có một ca bán hàng chưa đóng. Vui lòng kết ca hiện tại trước khi mở ca mới.'],
                ]);
            }

            $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;

            return CashShift::create([
                'user_id' => $user->id,
                'opened_at' => now(),
                'opening_cash' => $openingCashVnd * 100,
                'note' => $cleanNote,
                'status' => 'open',
            ]);
        });
    }

    /**
     * Summarize a shift's revenue by payment method, cash inflows/outflows, and expected drawer cash.
     *
     * @return array<string, mixed>
     */
    public function summarizeShift(CashShift $shift): array
    {
        $salesStats = DB::table('sales')
            ->where('cash_shift_id', $shift->id)
            ->where('status', 'Completed')
            ->selectRaw('
                COUNT(*) as sales_count,
                COALESCE(SUM(total_amount), 0) as total_cents,
                COALESCE(SUM(change_amount), 0) as change_cents,
                COALESCE(SUM(due_amount), 0) as due_cents
            ')
            ->first();

        $salesCount = (int) ($salesStats->sales_count ?? 0);
        $grossSalesVnd = (int) round(((int) ($salesStats->total_cents ?? 0)) / 100);
        $changeGivenVnd = (int) round(((int) ($salesStats->change_cents ?? 0)) / 100);
        $totalDueVnd = (int) round(((int) ($salesStats->due_cents ?? 0)) / 100);

        $paymentRows = DB::table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.cash_shift_id', $shift->id)
            ->where('sales.status', 'Completed')
            ->select('sale_payments.payment_method', DB::raw('COALESCE(SUM(sale_payments.amount), 0) as total_cents'))
            ->groupBy('sale_payments.payment_method')
            ->get();

        $byMethod = [
            'Cash' => 0,
            'Bank Transfer' => 0,
            'Card' => 0,
            'E-Wallet' => 0,
        ];
        $pointsRedeemedVnd = 0;

        foreach ($paymentRows as $row) {
            $method = (string) $row->payment_method;
            $amountVnd = (int) round(((int) $row->total_cents) / 100);
            if (in_array(strtolower(trim($method)), ['points', 'loyalty_points', 'debt credit', 'debt_credit'], true)) {
                if (in_array(strtolower(trim($method)), ['points', 'loyalty_points'], true)) {
                    $pointsRedeemedVnd += $amountVnd;
                }
                continue;
            }
            $byMethod[$method] = ($byMethod[$method] ?? 0) + $amountVnd;
        }

        $cashRefundsVnd = 0;
        if (Schema::hasTable('sale_returns') && Schema::hasColumn('sale_returns', 'cash_shift_id')) {
            $refundCents = (int) DB::table('sale_return_payments')
                ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_payments.sale_return_id')
                ->where('sale_returns.cash_shift_id', $shift->id)
                ->where('sale_returns.status', 'Completed')
                ->where('sale_return_payments.payment_method', 'Cash')
                ->sum('sale_return_payments.amount');

            $cashRefundsVnd = (int) round($refundCents / 100);
        }

        $openingCashVnd = (int) round($shift->opening_cash);
        // Note: SalePayment('Cash') stores net cash collected (= cash_tendered - change_given).
        $cashSalesNetVnd = $byMethod['Cash'];
        $cashTenderedVnd = $cashSalesNetVnd + $changeGivenVnd;

        $cashbookShift = app(\Modules\Cashbook\Services\CashbookService::class)->shiftCashSummary($shift->id);
        $cashbookCashInVnd = $cashbookShift['cash_in'];
        $cashbookCashOutVnd = $cashbookShift['cash_out'];
        $otherCashInVnd = max(0, $cashbookCashInVnd - $cashSalesNetVnd);
        $otherCashOutVnd = max(0, $cashbookCashOutVnd - $cashRefundsVnd);

        // Expected drawer cash is derived from the Cashbook ledger for this shift
        $expectedCashVnd = $openingCashVnd + $cashbookCashInVnd - $cashbookCashOutVnd;

        $countedCashVnd = $shift->counted_cash !== null ? (int) round($shift->counted_cash) : null;
        $differenceVnd = $shift->difference !== null
            ? (int) round($shift->difference)
            : ($countedCashVnd !== null ? ($countedCashVnd - $expectedCashVnd) : null);

        return [
            'sales_count' => $salesCount,
            'gross_sales_total' => $grossSalesVnd,
            'total_due' => $totalDueVnd,
            'by_method' => $byMethod,
            'points_redeemed_amount' => $pointsRedeemedVnd,
            'total_collected' => array_sum($byMethod),
            'opening_cash' => $openingCashVnd,
            'cash_tendered' => $cashTenderedVnd,
            'change_given' => $changeGivenVnd,
            'cash_sales_net' => $cashSalesNetVnd,
            'cash_refunds' => $cashRefundsVnd,
            'cashbook_cash_in' => $cashbookCashInVnd,
            'cashbook_cash_out' => $cashbookCashOutVnd,
            'other_cash_in' => $otherCashInVnd,
            'other_cash_out' => $otherCashOutVnd,
            'expected_cash' => $shift->status === 'closed' && $shift->expected_cash !== null
                ? (int) round($shift->expected_cash)
                : $expectedCashVnd,
            'counted_cash' => $countedCashVnd,
            'difference' => $differenceVnd,
        ];
    }

    public function closeShift(CashShift $shift, int $countedCashVnd, ?string $note = null): CashShift
    {
        if ($countedCashVnd < 0) {
            throw ValidationException::withMessages([
                'counted_cash' => ['Tiền mặt đếm thực tế không được nhỏ hơn 0.'],
            ]);
        }

        return DB::transaction(function () use ($shift, $countedCashVnd, $note) {
            /** @var CashShift $locked */
            $locked = CashShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'open') {
                throw ValidationException::withMessages([
                    'shift' => ['Ca bán hàng này đã đóng và bị khóa, không thể sửa đổi hay kết ca lại.'],
                ]);
            }

            $summary = $this->summarizeShift($locked);
            $expectedCashVnd = (int) $summary['expected_cash'];
            $differenceVnd = $countedCashVnd - $expectedCashVnd;

            $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : $locked->note;

            $locked->update([
                'closed_at' => now(),
                'counted_cash' => $countedCashVnd * 100,
                'expected_cash' => $expectedCashVnd * 100,
                'difference' => $differenceVnd * 100,
                'note' => $cleanNote,
                'status' => 'closed',
            ]);

            return $locked->fresh(['user']);
        });
    }
}
