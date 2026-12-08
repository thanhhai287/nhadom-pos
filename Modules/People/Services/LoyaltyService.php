<?php

namespace Modules\People\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\People\Entities\Customer;
use Modules\People\Entities\CustomerGroup;
use Modules\People\Entities\LoyaltyTransaction;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\Setting\Entities\Setting;

class LoyaltyService
{
    /**
     * Resolve effective loyalty configuration in whole VND.
     *
     * @return array{
     *     enabled: bool,
     *     earn_amount: int,
     *     point_value: int,
     *     allow_on_discounted_orders: bool
     * }
     */
    public function resolveConfig(?Setting $setting = null): array
    {
        $setting = $setting ?? Setting::without(['currency'])->first();

        return [
            'enabled' => (bool) ($setting?->loyalty_enabled ?? true),
            'earn_amount' => max(1, (int) round($setting?->loyalty_earn_amount ?? 10000)),
            'point_value' => max(1, (int) round($setting?->loyalty_point_value ?? 1000)),
            'allow_on_discounted_orders' => (bool) ($setting?->loyalty_allow_on_discounted_orders ?? false),
        ];
    }

    /**
     * Calculate integer points earned for an order.
     * - Walk-in customer (id = 1) never earns points.
     * - Portion paid by points does NOT earn points: base = max(0, total_vnd - points_redeemed_amount_vnd).
     * - Discounted orders earn 0 points unless loyalty_allow_on_discounted_orders = true.
     * - Uses integer truncation (intdiv).
     */
    public function calculateEarnedPoints(
        int $totalVnd,
        int $pointsRedeemedAmountVnd,
        bool $hasDiscount,
        ?Setting $setting = null,
        ?Customer $customer = null
    ): int {
        if ($customer === null || (int) $customer->id === 1) {
            return 0;
        }

        $config = $this->resolveConfig($setting);
        if (!$config['enabled']) {
            return 0;
        }

        if ($hasDiscount && !$config['allow_on_discounted_orders']) {
            return 0;
        }

        $earnBaseVnd = max(0, $totalVnd - max(0, $pointsRedeemedAmountVnd));
        if ($earnBaseVnd <= 0) {
            return 0;
        }

        return intdiv($earnBaseVnd, $config['earn_amount']);
    }

    /**
     * Redeem points for a POS sale. Expects $lockedCustomer to be locked inside an active transaction.
     */
    public function redeemForSale(
        Customer $lockedCustomer,
        Sale $sale,
        int $pointsToRedeem,
        ?User $user = null
    ): LoyaltyTransaction {
        if ((int) $lockedCustomer->id === 1) {
            throw ValidationException::withMessages([
                'payments' => ['Khách lẻ không thể sử dụng điểm tích lũy để thanh toán.'],
            ]);
        }

        if ($pointsToRedeem <= 0) {
            throw ValidationException::withMessages([
                'payments' => ['Số điểm thanh toán phải lớn hơn 0.'],
            ]);
        }

        $before = (int) ($lockedCustomer->points ?? 0);
        if ($pointsToRedeem > $before) {
            throw ValidationException::withMessages([
                'payments' => [
                    sprintf(
                        'Khách hàng hiện chỉ có %d điểm tích lũy, không đủ để dùng %d điểm.',
                        $before,
                        $pointsToRedeem
                    ),
                ],
            ]);
        }

        $after = $before - $pointsToRedeem;
        $lockedCustomer->update(['points' => $after]);

        return LoyaltyTransaction::create([
            'customer_id' => $lockedCustomer->id,
            'type' => LoyaltyTransaction::TYPE_REDEEM,
            'points' => -$pointsToRedeem,
            'balance_before' => $before,
            'balance_after' => $after,
            'reference_type' => $sale->getMorphClass(),
            'reference_id' => $sale->id,
            'note' => sprintf('Đổi %d điểm thanh toán đơn %s', $pointsToRedeem, $sale->reference),
            'user_id' => $user?->id ?? auth()->id(),
            'created_at' => now(),
        ]);
    }

    /**
     * Award earned points for a POS sale. Expects $lockedCustomer to be locked inside an active transaction.
     */
    public function earnForSale(
        Customer $lockedCustomer,
        Sale $sale,
        int $pointsToEarn,
        ?User $user = null
    ): ?LoyaltyTransaction {
        if ((int) $lockedCustomer->id === 1 || $pointsToEarn <= 0) {
            return null;
        }

        $before = (int) ($lockedCustomer->points ?? 0);
        $after = $before + $pointsToEarn;
        $lockedCustomer->update(['points' => $after]);

        return LoyaltyTransaction::create([
            'customer_id' => $lockedCustomer->id,
            'type' => LoyaltyTransaction::TYPE_EARN,
            'points' => $pointsToEarn,
            'balance_before' => $before,
            'balance_after' => $after,
            'reference_type' => $sale->getMorphClass(),
            'reference_id' => $sale->id,
            'note' => sprintf('Tích điểm mua hàng đơn %s', $sale->reference),
            'user_id' => $user?->id ?? auth()->id(),
            'created_at' => now(),
        ]);
    }

    /**
     * Proportionally deduct earned loyalty points when items are returned from an invoice.
     * Supports multiple partial returns without cumulative rounding drift or over-deduction.
     */
    public function deductForSaleReturn(
        Sale $sale,
        SaleReturn $saleReturn,
        int $returnRefundVnd,
        int $previousRefundsVnd,
        ?User $user = null
    ): ?LoyaltyTransaction {
        if (!$sale->customer_id || (int) $sale->customer_id === 1) {
            return null;
        }

        if (!Schema::hasTable('loyalty_transactions') || !Schema::hasColumn('customers', 'points')) {
            return null;
        }

        $origPointsEarned = max(0, (int) ($sale->points_earned ?? 0));
        $saleTotalVnd = max(0, (int) round($sale->total_amount));

        if ($origPointsEarned <= 0 || $saleTotalVnd <= 0 || $returnRefundVnd <= 0) {
            return null;
        }

        /** @var Customer|null $customer */
        $customer = Customer::query()->whereKey($sale->customer_id)->lockForUpdate()->first();
        if ($customer === null) {
            return null;
        }

        $completedReturnIds = DB::table('sale_returns')
            ->where('sale_id', $sale->id)
            ->where('status', 'Completed')
            ->pluck('id')
            ->all();

        $alreadyDeducted = empty($completedReturnIds)
            ? 0
            : abs((int) DB::table('loyalty_transactions')
                ->where('customer_id', $customer->id)
                ->where('type', LoyaltyTransaction::TYPE_RETURN_DEDUCT)
                ->where('reference_type', $saleReturn->getMorphClass())
                ->whereIn('reference_id', $completedReturnIds)
                ->sum('points'));

        $cumulativeRefundVnd = min($saleTotalVnd, max(0, $previousRefundsVnd) + $returnRefundVnd);
        $targetCumulativeDeducted = $cumulativeRefundVnd >= $saleTotalVnd
            ? $origPointsEarned
            : min($origPointsEarned, (int) round($origPointsEarned * $cumulativeRefundVnd / $saleTotalVnd));

        $pointsToDeduct = max(
            0,
            min($origPointsEarned - $alreadyDeducted, $targetCumulativeDeducted - $alreadyDeducted)
        );

        if ($pointsToDeduct <= 0) {
            return null;
        }

        $before = (int) ($customer->points ?? 0);
        $after = $before - $pointsToDeduct;
        $customer->update(['points' => $after]);

        return LoyaltyTransaction::create([
            'customer_id' => $customer->id,
            'type' => LoyaltyTransaction::TYPE_RETURN_DEDUCT,
            'points' => -$pointsToDeduct,
            'balance_before' => $before,
            'balance_after' => $after,
            'reference_type' => $saleReturn->getMorphClass(),
            'reference_id' => $saleReturn->id,
            'note' => sprintf(
                'Trừ %d điểm do trả hàng phiếu %s (hóa đơn gốc %s)',
                $pointsToDeduct,
                $saleReturn->reference,
                $sale->reference
            ),
            'user_id' => $user?->id ?? auth()->id(),
            'created_at' => now(),
        ]);
    }

    /**
     * Ledger type for reversals caused by deleting a sale.
     */
    public const TYPE_SALE_DELETE_REVERSAL = 'sale_delete_reversal';

    /**
     * Take back the points a sale earned, because the sale is being deleted (from the ledger rows).
     * Expects $lockedCustomer to be locked inside an active transaction. The balance may go
     * negative when the customer has already spent those points (accurate accounting).
     */
    public function reverseEarnedForDeletedSale(Customer $lockedCustomer, Sale $sale, ?User $user = null): ?LoyaltyTransaction
    {
        $netEarned = $this->netLedgerPointsForSale($lockedCustomer, $sale, LoyaltyTransaction::TYPE_EARN);
        if ($netEarned <= 0) {
            return null;
        }

        return $this->writeSaleDeleteReversal(
            $lockedCustomer,
            $sale,
            -$netEarned,
            sprintf('Thu hồi %d điểm đã tích do xóa đơn %s', $netEarned, $sale->reference),
            $user
        );
    }

    /**
     * Give back the points a deleted sale had redeemed as payment.
     * Expects $lockedCustomer to be locked inside an active transaction.
     */
    public function restoreRedeemedForDeletedSale(Customer $lockedCustomer, Sale $sale, ?User $user = null): ?LoyaltyTransaction
    {
        $netRedeemed = -$this->netLedgerPointsForSale($lockedCustomer, $sale, LoyaltyTransaction::TYPE_REDEEM);
        if ($netRedeemed <= 0) {
            return null;
        }

        return $this->writeSaleDeleteReversal(
            $lockedCustomer,
            $sale,
            $netRedeemed,
            sprintf('Hoàn lại %d điểm đã dùng thanh toán do xóa đơn %s', $netRedeemed, $sale->reference),
            $user
        );
    }

    /**
     * Signed sum of the sale's loyalty ledger rows of one type for this customer.
     */
    private function netLedgerPointsForSale(Customer $customer, Sale $sale, string $type): int
    {
        if ((int) $customer->id === 1 || !Schema::hasTable('loyalty_transactions')) {
            return 0;
        }

        return (int) LoyaltyTransaction::query()
            ->where('customer_id', $customer->id)
            ->where('reference_type', $sale->getMorphClass())
            ->where('reference_id', $sale->id)
            ->where('type', $type)
            ->sum('points');
    }

    private function writeSaleDeleteReversal(
        Customer $lockedCustomer,
        Sale $sale,
        int $signedPoints,
        string $note,
        ?User $user
    ): LoyaltyTransaction {
        $before = (int) ($lockedCustomer->points ?? 0);
        $after = $before + $signedPoints;
        $lockedCustomer->update(['points' => $after]);

        return LoyaltyTransaction::create([
            'customer_id' => $lockedCustomer->id,
            'type' => self::TYPE_SALE_DELETE_REVERSAL,
            'points' => $signedPoints,
            'balance_before' => $before,
            'balance_after' => $after,
            'reference_type' => $sale->getMorphClass(),
            'reference_id' => $sale->id,
            'note' => $note,
            'user_id' => $user?->id ?? auth()->id(),
            'created_at' => now(),
        ]);
    }

    /**
     * Manually add or subtract loyalty points for a customer with mandatory reason note.
     */
    public function adjustManually(
        Customer $customerInput,
        int $signedPoints,
        string $note,
        ?User $user = null
    ): LoyaltyTransaction {
        if ((int) $customerInput->id === 1) {
            throw ValidationException::withMessages([
                'customer' => ['Không thể điều chỉnh điểm tích lũy cho Khách lẻ.'],
            ]);
        }

        if ($signedPoints === 0) {
            throw ValidationException::withMessages([
                'points' => ['Số điểm điều chỉnh phải khác 0.'],
            ]);
        }

        $cleanNote = trim($note);
        if ($cleanNote === '') {
            throw ValidationException::withMessages([
                'note' => ['Vui lòng nhập lý do điều chỉnh điểm tích lũy.'],
            ]);
        }

        return DB::transaction(function () use ($customerInput, $signedPoints, $cleanNote, $user) {
            /** @var Customer $customer */
            $customer = Customer::query()->whereKey($customerInput->id)->lockForUpdate()->firstOrFail();

            $before = (int) ($customer->points ?? 0);
            $after = $before + $signedPoints;

            if ($after < 0) {
                throw ValidationException::withMessages([
                    'points' => [
                        sprintf(
                            'Số điểm trừ (%d điểm) vượt quá số điểm hiện có của khách hàng (%d điểm).',
                            abs($signedPoints),
                            max(0, $before)
                        ),
                    ],
                ]);
            }

            $customer->update(['points' => $after]);

            return LoyaltyTransaction::create([
                'customer_id' => $customer->id,
                'type' => LoyaltyTransaction::TYPE_MANUAL_ADJUST,
                'points' => $signedPoints,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_type' => null,
                'reference_id' => null,
                'note' => $cleanNote,
                'user_id' => $user?->id ?? auth()->id(),
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Ledger type for points given back because returned goods had been paid with points.
     */
    public const TYPE_RETURN_RESTORE = 'return_restore';

    /**
     * Give back $points loyalty points that the original sale redeemed as payment, for the value of the
     * returned goods (amount decided by SaleReturnService). Locks the customer row; call inside the
     * return's DB transaction.
     */
    public function restoreRedeemedForSaleReturn(
        Sale $sale,
        SaleReturn $saleReturn,
        int $points,
        ?User $user = null
    ): ?LoyaltyTransaction {
        if ($points <= 0 || !$sale->customer_id || (int) $sale->customer_id === 1) {
            return null;
        }

        if (!Schema::hasTable('loyalty_transactions') || !Schema::hasColumn('customers', 'points')) {
            return null;
        }

        /** @var Customer|null $customer */
        $customer = Customer::query()->whereKey($sale->customer_id)->lockForUpdate()->first();
        if ($customer === null) {
            return null;
        }

        $before = (int) ($customer->points ?? 0);
        $after = $before + $points;
        $customer->update(['points' => $after]);

        return LoyaltyTransaction::create([
            'customer_id' => $customer->id,
            'type' => self::TYPE_RETURN_RESTORE,
            'points' => $points,
            'balance_before' => $before,
            'balance_after' => $after,
            'reference_type' => $saleReturn->getMorphClass(),
            'reference_id' => $saleReturn->id,
            'note' => sprintf(
                'Hoàn %d điểm đã dùng thanh toán do trả hàng phiếu %s (hóa đơn gốc %s)',
                $points,
                $saleReturn->reference,
                $sale->reference
            ),
            'user_id' => $user?->id ?? auth()->id(),
            'created_at' => now(),
        ]);
    }

    /**
     * Compute net spend (Completed Sales minus Completed Sale Returns) for one customer in whole VND.
     */
    public function calculateCustomerNetSpendVnd(int $customerId): int
    {
        if ($customerId <= 1) {
            return 0;
        }

        $salesCents = Schema::hasTable('sales')
            ? (int) DB::table('sales')
                ->where('customer_id', $customerId)
                ->where('status', 'Completed')
                ->sum('total_amount')
            : 0;

        $returnsCents = Schema::hasTable('sale_returns')
            ? (int) DB::table('sale_returns')
                ->where('customer_id', $customerId)
                ->where('status', 'Completed')
                ->sum('total_amount')
            : 0;

        return max(0, (int) round(($salesCents - $returnsCents) / 100));
    }

    /**
     * Evaluate all real customers' net spend and automatically upgrade them to the highest
     * qualifying CustomerGroup where auto_upgrade = true and min_spend > 0.
     * Never downgrades a customer already in a higher min_spend tier.
     *
     * @return array{
     *     evaluated: int,
     *     upgraded: int,
     *     upgrades: array<int, array{customer_id: int, from_group_id: ?int, to_group_id: int, net_spend: int}>
     * }
     */
    public function upgradeCustomerGroups(): array
    {
        if (!Schema::hasTable('customer_groups') || !Schema::hasTable('customers')) {
            return ['evaluated' => 0, 'upgraded' => 0, 'upgrades' => []];
        }

        $allGroups = CustomerGroup::query()->get()->keyBy('id');
        if ($allGroups->isEmpty()) {
            return ['evaluated' => 0, 'upgraded' => 0, 'upgrades' => []];
        }

        $autoTiers = $allGroups
            ->filter(static function (CustomerGroup $group): bool {
                $isAuto = (bool) ($group->auto_upgrade ?? true);
                $rawMinSpend = (int) $group->getRawOriginal('min_spend');

                return $isAuto && $rawMinSpend > 0;
            })
            ->sort(static function (CustomerGroup $a, CustomerGroup $b): int {
                $cmpSpend = ((int) $b->getRawOriginal('min_spend')) <=> ((int) $a->getRawOriginal('min_spend'));
                if ($cmpSpend !== 0) {
                    return $cmpSpend;
                }
                $cmpDisc = ((int) $b->default_discount_percent) <=> ((int) $a->default_discount_percent);
                if ($cmpDisc !== 0) {
                    return $cmpDisc;
                }

                return ((int) $b->id) <=> ((int) $a->id);
            })
            ->values();

        if ($autoTiers->isEmpty()) {
            return ['evaluated' => 0, 'upgraded' => 0, 'upgrades' => []];
        }

        $salesByCustomer = Schema::hasTable('sales')
            ? DB::table('sales')
                ->where('status', 'Completed')
                ->whereNotNull('customer_id')
                ->where('customer_id', '!=', 1)
                ->select('customer_id', DB::raw('COALESCE(SUM(total_amount), 0) as total_cents'))
                ->groupBy('customer_id')
                ->pluck('total_cents', 'customer_id')
            : collect();

        $returnsByCustomer = Schema::hasTable('sale_returns')
            ? DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereNotNull('customer_id')
                ->where('customer_id', '!=', 1)
                ->select('customer_id', DB::raw('COALESCE(SUM(total_amount), 0) as return_cents'))
                ->groupBy('customer_id')
                ->pluck('return_cents', 'customer_id')
            : collect();

        $customers = Customer::query()
            ->where('id', '!=', 1)
            ->orderBy('id')
            ->get(['id', 'customer_group_id']);

        $evaluated = 0;
        $upgraded = 0;
        $upgrades = [];

        foreach ($customers as $customer) {
            $evaluated++;
            $cid = (int) $customer->id;
            $netSpendCents = max(
                0,
                (int) ($salesByCustomer[$cid] ?? 0) - (int) ($returnsByCustomer[$cid] ?? 0)
            );

            if ($netSpendCents <= 0) {
                continue;
            }

            /** @var CustomerGroup|null $qualifyingTier */
            $qualifyingTier = $autoTiers->first(
                static fn (CustomerGroup $tier): bool => ((int) $tier->getRawOriginal('min_spend')) <= $netSpendCents
            );

            if ($qualifyingTier === null) {
                continue;
            }

            $currentGroupId = $customer->customer_group_id ? (int) $customer->customer_group_id : null;
            if ($currentGroupId === (int) $qualifyingTier->id) {
                continue;
            }

            /** @var CustomerGroup|null $currentGroup */
            $currentGroup = $currentGroupId !== null ? $allGroups->get($currentGroupId) : null;

            // Khách đang thuộc nhóm quản lý thủ công (auto_upgrade = false, vd. Đại lý / Khách sỉ / VIP
            // do nhân viên gán) thì giữ nguyên, không bị job nâng hạng tự động chuyển sang nhóm khác.
            if ($currentGroup !== null && !(bool) ($currentGroup->auto_upgrade ?? true)) {
                continue;
            }

            $currentMinSpendCents = $currentGroup !== null ? (int) $currentGroup->getRawOriginal('min_spend') : -1;
            $targetMinSpendCents = (int) $qualifyingTier->getRawOriginal('min_spend');

            if ($targetMinSpendCents > $currentMinSpendCents) {
                $customer->update(['customer_group_id' => $qualifyingTier->id]);
                $upgraded++;
                $upgrades[] = [
                    'customer_id' => $cid,
                    'from_group_id' => $currentGroupId,
                    'to_group_id' => (int) $qualifyingTier->id,
                    'net_spend' => (int) round($netSpendCents / 100),
                ];
            }
        }

        return [
            'evaluated' => $evaluated,
            'upgraded' => $upgraded,
            'upgrades' => $upgrades,
        ];
    }
}
