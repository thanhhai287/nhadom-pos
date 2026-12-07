<?php

namespace Modules\Cashbook\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Services\CashbookService;
use Modules\Expense\Entities\Expense;

class MigrateExpensesToCashbookCommand extends Command
{
    protected $signature = 'cashbook:migrate-expenses';

    protected $description = 'Chuyển đổi toàn bộ bản ghi expenses sang phiếu chi Sổ quỹ (idempotent, không tạo trùng)';

    public function handle(CashbookService $cashbookService): int
    {
        if (!Schema::hasTable('expenses') || !Schema::hasTable('cash_vouchers')) {
            $this->warn('Bảng expenses hoặc cash_vouchers chưa tồn tại.');
            return self::SUCCESS;
        }

        $cashbookService->ensureDefaultCatalog();
        $defaultAccount = $cashbookService->resolveAccountForPaymentMethod('Cash');

        $expenses = Expense::with('category')->orderBy('id')->get();
        $migrated = 0;
        $skipped = 0;

        foreach ($expenses as $expense) {
            $alreadyExists = CashVoucher::withTrashed()
                ->where('reference_type', $expense->getMorphClass())
                ->where('reference_id', $expense->id)
                ->where('kind', CashVoucher::KIND_PAYMENT)
                ->exists();

            if ($alreadyExists) {
                $skipped++;
                continue;
            }

            $rawCents = (int) $expense->getRawOriginal('amount');
            $amountVnd = (int) round($rawCents / 100);
            if ($amountVnd <= 0) {
                $skipped++;
                continue;
            }

            $rawDate = $expense->getRawOriginal('date');
            if (!empty($rawDate)) {
                $parsedDate = Carbon::parse($rawDate);
                if ($expense->created_at && $expense->created_at->isSameDay($parsedDate)) {
                    $voucherDate = $expense->created_at;
                } else {
                    $voucherDate = $parsedDate->setTime(9, 0, 0);
                }
            } else {
                $voucherDate = $expense->created_at ?? now();
            }

            $categoryName = $expense->category?->category_name ?? 'Chi phí cửa hàng';
            $details = $expense->details ? trim((string) $expense->details) : '';
            $note = sprintf(
                '[%s] %s%s',
                $expense->reference,
                $categoryName,
                $details !== '' ? ' — ' . $details : ''
            );

            $cashbookService->record([
                'kind' => CashVoucher::KIND_PAYMENT,
                'type_code' => CashVoucherType::CODE_OPERATING_EXPENSE,
                'cash_account_id' => $defaultAccount->id,
                'amount' => $amountVnd,
                'reference' => $expense,
                'voucher_date' => $voucherDate,
                'user_id' => null,
                'cash_shift_id' => null,
                'affects_pnl' => true,
                'note' => $note,
            ]);

            $migrated++;
        }

        $this->info(sprintf(
            'Đã chuyển %d khoản chi phí sang Sổ quỹ (bỏ qua %d khoản đã chuyển hoặc bằng 0).',
            $migrated,
            $skipped
        ));

        return self::SUCCESS;
    }
}
