<?php

namespace Modules\People\Console;

use Illuminate\Console\Command;
use Modules\People\Services\DebtService;

class RecalculateDebtCommand extends Command
{
    protected $signature = 'debt:recalculate';

    protected $description = 'Tính lại và đồng bộ công nợ khách hàng (customers.debt_amount) và nhà cung cấp (suppliers.debt_amount) từ chứng từ thực tế';

    public function handle(DebtService $debtService): int
    {
        $stats = $debtService->recalculateAll();

        $this->info(sprintf(
            'Đã đối soát công nợ hoàn tất: cập nhật %d khách hàng, %d nhà cung cấp, bổ sung %d mã token công nợ công khai.',
            $stats['customers_updated'],
            $stats['suppliers_updated'],
            $stats['tokens_backfilled']
        ));

        return self::SUCCESS;
    }
}
