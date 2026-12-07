<?php

namespace Modules\People\Console;

use Illuminate\Console\Command;
use Modules\People\Services\LoyaltyService;

class UpgradeCustomerGroupsCommand extends Command
{
    protected $signature = 'loyalty:upgrade-groups';

    protected $description = 'Xét tổng chi tiêu thuần của khách hàng và tự động nâng hạng nhóm khách hàng đủ điều kiện';

    public function handle(LoyaltyService $loyaltyService): int
    {
        $result = $loyaltyService->upgradeCustomerGroups();

        $this->info(sprintf(
            'Đã xét %d khách hàng, nâng hạng %d khách hàng.',
            $result['evaluated'],
            $result['upgraded']
        ));

        return self::SUCCESS;
    }
}
