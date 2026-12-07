<?php

namespace Modules\Reports\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class ReportService
{
    public const PAYMENT_METHOD_BUCKETS = [
        'cash' => 'Tiền mặt',
        'bank_transfer' => 'Chuyển khoản',
        'card' => 'Thẻ',
        'ewallet' => 'Ví điện tử',
    ];

    public const SALES_GROUP_BY_OPTIONS = [
        'time' => 'Theo thời gian',
        'product' => 'Theo sản phẩm',
        'category' => 'Theo danh mục',
        'staff' => 'Theo nhân viên',
        'customer' => 'Theo khách hàng',
    ];

    /**
     * Resolve date filter bounds, defaulting to current month: now()->startOfMonth() -> now()->endOfMonth().
     * Also accepts optional single-day shortcut $singleDate when $startDate and $endDate are omitted.
     *
     * @return array{start: Carbon, end: Carbon, start_date: string, end_date: string}
     */
    public function resolveDateRange(?string $startDate = null, ?string $endDate = null, ?string $singleDate = null): array
    {
        $now = now();

        $cleanSingle = $singleDate !== null ? trim($singleDate) : '';
        $cleanStart = $startDate !== null ? trim($startDate) : '';
        $cleanEnd = $endDate !== null ? trim($endDate) : '';

        if ($cleanSingle !== '' && $cleanStart === '' && $cleanEnd === '') {
            $cleanStart = $cleanSingle;
            $cleanEnd = $cleanSingle;
        }

        try {
            $start = $cleanStart !== ''
                ? Carbon::parse($cleanStart)->startOfDay()
                : $now->copy()->startOfMonth()->startOfDay();
        } catch (\Throwable) {
            $start = $now->copy()->startOfMonth()->startOfDay();
        }

        try {
            $end = $cleanEnd !== ''
                ? Carbon::parse($cleanEnd)->endOfDay()
                : $now->copy()->endOfMonth()->endOfDay();
        } catch (\Throwable) {
            $end = $now->copy()->endOfMonth()->endOfDay();
        }

        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        return [
            'start' => $start,
            'end' => $end,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
        ];
    }

    /**
     * Normalize any payment method string into one of the 4 canonical buckets (or null for non-cash settlement).
     */
    public static function normalizePaymentMethodBucket(?string $method, ?string $fallbackAccountType = null): ?string
    {
        if ($method !== null) {
            $norm = strtolower(trim($method));
            if (in_array($norm, ['points', 'loyalty_points', 'debt credit', 'debt_credit', 'credit'], true)) {
                return null;
            }
            if (in_array($norm, ['cash', 'tiền mặt'], true)) {
                return 'cash';
            }
            if (in_array($norm, ['bank transfer', 'bank_transfer', 'cheque', 'chuyển khoản'], true)) {
                return 'bank_transfer';
            }
            if (in_array($norm, ['card', 'credit card', 'thẻ'], true)) {
                return 'card';
            }
            if (in_array($norm, ['e-wallet', 'ewallet', 'ví điện tử'], true)) {
                return 'ewallet';
            }
        }

        if ($fallbackAccountType !== null) {
            return match ($fallbackAccountType) {
                CashAccount::TYPE_BANK => 'bank_transfer',
                CashAccount::TYPE_EWALLET => 'ewallet',
                default => 'cash',
            };
        }

        return 'cash';
    }

    /**
     * 1. Báo cáo cuối ngày (End-of-Day Report).
     * Supports filtering by date range (or single date), employee (user_id), and shift (cash_shift_id).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function endOfDayReport(array $filters = []): array
    {
        $range = $this->resolveDateRange(
            isset($filters['start_date']) ? (string) $filters['start_date'] : null,
            isset($filters['end_date']) ? (string) $filters['end_date'] : null,
            isset($filters['date']) ? (string) $filters['date'] : null
        );
        $start = $range['start'];
        $end = $range['end'];

        $userId = !empty($filters['user_id']) ? (int) $filters['user_id'] : null;
        $cashShiftId = !empty($filters['cash_shift_id']) ? (int) $filters['cash_shift_id'] : null;

        // 1. Completed Sales
        $salesQuery = DB::table('sales')
            ->where('status', 'Completed')
            ->whereBetween('date', [$start, $end]);

        if ($userId !== null && Schema::hasColumn('sales', 'user_id')) {
            $salesQuery->where('user_id', $userId);
        }
        if ($cashShiftId !== null && Schema::hasColumn('sales', 'cash_shift_id')) {
            $salesQuery->where('cash_shift_id', $cashShiftId);
        }

        $salesStats = $salesQuery
            ->selectRaw('
                COUNT(*) as orders_count,
                COALESCE(SUM(total_amount), 0) as total_cents,
                COALESCE(SUM(discount_amount), 0) as discount_cents,
                COALESCE(SUM(due_amount), 0) as due_cents
            ')
            ->first();

        $ordersCount = (int) ($salesStats->orders_count ?? 0);
        $grossSalesVnd = (int) round(((int) ($salesStats->total_cents ?? 0)) / 100);
        $discountTotalVnd = (int) round(((int) ($salesStats->discount_cents ?? 0)) / 100);
        $creditSalesDueVnd = (int) round(((int) ($salesStats->due_cents ?? 0)) / 100);

        // 2. Completed Sale Returns
        $returnsCount = 0;
        $returnsAmountVnd = 0;
        if (Schema::hasTable('sale_returns')) {
            $returnsQuery = DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereBetween('date', [$start, $end]);

            if ($userId !== null && Schema::hasColumn('sale_returns', 'user_id')) {
                $returnsQuery->where('user_id', $userId);
            }
            if ($cashShiftId !== null && Schema::hasColumn('sale_returns', 'cash_shift_id')) {
                $returnsQuery->where('cash_shift_id', $cashShiftId);
            }

            $retStats = $returnsQuery
                ->selectRaw('COUNT(*) as returns_count, COALESCE(SUM(total_amount), 0) as return_cents')
                ->first();

            $returnsCount = (int) ($retStats->returns_count ?? 0);
            $returnsAmountVnd = (int) round(((int) ($retStats->return_cents ?? 0)) / 100);
        }

        $netSalesRevenueVnd = $grossSalesVnd - $returnsAmountVnd;

        // 3. Direct sale receipts by payment method (excluding DEBT/ payments which are counted in debt collections)
        $saleReceiptsByMethod = [
            'cash' => 0,
            'bank_transfer' => 0,
            'card' => 0,
            'ewallet' => 0,
        ];
        $pointsRedeemedVnd = 0;

        if (Schema::hasTable('sale_payments')) {
            $spQuery = DB::table('sale_payments as sp')
                ->join('sales as s', 's.id', '=', 'sp.sale_id')
                ->where('s.status', 'Completed')
                ->whereBetween('sp.date', [$start, $end])
                ->where(function ($q) {
                    $q->whereNull('sp.reference')
                        ->orWhere('sp.reference', 'not like', 'DEBT/%');
                });

            if ($userId !== null && Schema::hasColumn('sales', 'user_id')) {
                $spQuery->where('s.user_id', $userId);
            }
            if ($cashShiftId !== null && Schema::hasColumn('sales', 'cash_shift_id')) {
                $spQuery->where('s.cash_shift_id', $cashShiftId);
            }

            $spRows = $spQuery
                ->select('sp.payment_method', DB::raw('COALESCE(SUM(sp.amount), 0) as amount_cents'))
                ->groupBy('sp.payment_method')
                ->get();

            foreach ($spRows as $spRow) {
                $amountVnd = (int) round(((int) $spRow->amount_cents) / 100);
                $rawMethod = (string) ($spRow->payment_method ?? '');
                if (in_array(strtolower(trim($rawMethod)), ['points', 'loyalty_points'], true)) {
                    $pointsRedeemedVnd += $amountVnd;
                    continue;
                }

                $bucket = self::normalizePaymentMethodBucket($rawMethod);
                if ($bucket !== null) {
                    $saleReceiptsByMethod[$bucket] += $amountVnd;
                }
            }
        }

        // 4. Customer debt collections (from Cashbook CUSTOMER_DEBT_COLLECTION vouchers, resolving exact payment method)
        $debtCollectionsByMethod = [
            'cash' => 0,
            'bank_transfer' => 0,
            'card' => 0,
            'ewallet' => 0,
        ];
        $debtCollectionsList = [];

        if (Schema::hasTable('cash_vouchers') && Schema::hasTable('cash_voucher_types')) {
            $salePaymentMorph = (new SalePayment())->getMorphClass();

            $debtQuery = DB::table('cash_vouchers as cv')
                ->join('cash_voucher_types as cvt', 'cvt.id', '=', 'cv.type_id')
                ->join('cash_accounts as ca', 'ca.id', '=', 'cv.cash_account_id')
                ->leftJoin('users as u', 'u.id', '=', 'cv.user_id')
                ->leftJoin('customers as c', function ($join) {
                    $join->on('c.id', '=', 'cv.counterparty_id')
                        ->where('cv.counterparty_type', '=', \Modules\People\Entities\Customer::class);
                })
                ->leftJoin('sale_payments as sp', function ($join) use ($salePaymentMorph) {
                    $join->on('sp.id', '=', 'cv.reference_id')
                        ->where('cv.reference_type', '=', $salePaymentMorph);
                })
                ->whereNull('cv.deleted_at')
                ->where('cv.kind', CashVoucher::KIND_RECEIPT)
                ->where('cvt.code', CashVoucherType::CODE_CUSTOMER_DEBT_COLLECTION)
                ->whereBetween('cv.voucher_date', [$start, $end]);

            if ($userId !== null) {
                $debtQuery->where('cv.user_id', $userId);
            }
            if ($cashShiftId !== null) {
                $debtQuery->where('cv.cash_shift_id', $cashShiftId);
            }

            $debtRows = $debtQuery
                ->select([
                    'cv.id',
                    'cv.code',
                    'cv.amount',
                    'cv.voucher_date',
                    'cv.note',
                    'ca.name as account_name',
                    'ca.type as account_type',
                    'u.name as user_name',
                    'c.customer_name',
                    'sp.payment_method as sale_payment_method',
                ])
                ->orderBy('cv.voucher_date')
                ->orderBy('cv.id')
                ->get();

            foreach ($debtRows as $dRow) {
                $amtVnd = (int) round(((int) $dRow->amount) / 100);
                $bucket = self::normalizePaymentMethodBucket(
                    $dRow->sale_payment_method ? (string) $dRow->sale_payment_method : null,
                    (string) $dRow->account_type
                ) ?? 'cash';

                $debtCollectionsByMethod[$bucket] += $amtVnd;
                $debtCollectionsList[] = [
                    'code' => (string) $dRow->code,
                    'voucher_date' => Carbon::parse($dRow->voucher_date)->format('d/m/Y H:i'),
                    'customer_name' => (string) ($dRow->customer_name ?: 'Khách hàng'),
                    'account_name' => (string) $dRow->account_name,
                    'method_bucket' => $bucket,
                    'method_label' => self::PAYMENT_METHOD_BUCKETS[$bucket] ?? 'Tiền mặt',
                    'user_name' => (string) ($dRow->user_name ?: '—'),
                    'note' => (string) ($dRow->note ?? ''),
                    'amount' => $amtVnd,
                ];
            }
        }

        // Combined actual receipts by method = direct sale receipts + debt collections
        $collectedByMethod = [];
        foreach (self::PAYMENT_METHOD_BUCKETS as $bKey => $bLabel) {
            $collectedByMethod[$bKey] = [
                'key' => $bKey,
                'label' => $bLabel,
                'sale_receipts' => $saleReceiptsByMethod[$bKey],
                'debt_collections' => $debtCollectionsByMethod[$bKey],
                'total' => $saleReceiptsByMethod[$bKey] + $debtCollectionsByMethod[$bKey],
            ];
        }

        $totalSaleReceiptsVnd = array_sum($saleReceiptsByMethod);
        $totalDebtCollectionsVnd = array_sum($debtCollectionsByMethod);
        $totalCollectedVnd = $totalSaleReceiptsVnd + $totalDebtCollectionsVnd;

        // 5. Payment vouchers (Phiếu chi trong ngày từ Sổ quỹ, excluding internal transfers and voided vouchers)
        $paymentVouchersList = [];
        $totalPaymentVouchersVnd = 0;
        $cashPaymentVouchersVnd = 0;

        if (Schema::hasTable('cash_vouchers')) {
            $pvQuery = DB::table('cash_vouchers as cv')
                ->join('cash_accounts as ca', 'ca.id', '=', 'cv.cash_account_id')
                ->leftJoin('cash_voucher_types as cvt', 'cvt.id', '=', 'cv.type_id')
                ->leftJoin('users as u', 'u.id', '=', 'cv.user_id')
                ->whereNull('cv.deleted_at')
                ->whereNull('cv.transfer_pair_id')
                ->where('cv.kind', CashVoucher::KIND_PAYMENT)
                ->where(function ($q) {
                    $q->whereNull('cvt.code')
                        ->orWhere('cvt.code', '!=', CashVoucherType::CODE_INTERNAL_TRANSFER_OUT);
                })
                ->whereBetween('cv.voucher_date', [$start, $end]);

            if ($userId !== null) {
                $pvQuery->where('cv.user_id', $userId);
            }
            if ($cashShiftId !== null) {
                $pvQuery->where('cv.cash_shift_id', $cashShiftId);
            }

            $pvRows = $pvQuery
                ->select([
                    'cv.id',
                    'cv.code',
                    'cv.amount',
                    'cv.voucher_date',
                    'cv.note',
                    'cv.affects_pnl',
                    'ca.name as account_name',
                    'ca.type as account_type',
                    'cvt.code as type_code',
                    'cvt.name as type_name',
                    'u.name as user_name',
                ])
                ->orderBy('cv.voucher_date')
                ->orderBy('cv.id')
                ->get();

            foreach ($pvRows as $pv) {
                $amtVnd = (int) round(((int) $pv->amount) / 100);
                $totalPaymentVouchersVnd += $amtVnd;
                if ($pv->account_type === CashAccount::TYPE_CASH) {
                    $cashPaymentVouchersVnd += $amtVnd;
                }

                $paymentVouchersList[] = [
                    'code' => (string) $pv->code,
                    'voucher_date' => Carbon::parse($pv->voucher_date)->format('d/m/Y H:i'),
                    'type_code' => (string) ($pv->type_code ?? ''),
                    'type_name' => (string) ($pv->type_name ?: 'Phiếu chi'),
                    'account_name' => (string) $pv->account_name,
                    'account_type' => (string) $pv->account_type,
                    'user_name' => (string) ($pv->user_name ?: '—'),
                    'note' => (string) ($pv->note ?? ''),
                    'affects_pnl' => (bool) $pv->affects_pnl,
                    'amount' => $amtVnd,
                ];
            }
        }

        return [
            'filters' => [
                'start_date' => $range['start_date'],
                'end_date' => $range['end_date'],
                'user_id' => $userId,
                'cash_shift_id' => $cashShiftId,
            ],
            'summary' => [
                'orders_count' => $ordersCount,
                'gross_sales' => $grossSalesVnd,
                'discount_total' => $discountTotalVnd,
                'credit_sales_due' => $creditSalesDueVnd,
                'returns_count' => $returnsCount,
                'returns_amount' => $returnsAmountVnd,
                'net_sales_revenue' => $netSalesRevenueVnd,
                'points_redeemed' => $pointsRedeemedVnd,
                'sale_receipts_total' => $totalSaleReceiptsVnd,
                'debt_collections_total' => $totalDebtCollectionsVnd,
                'total_collected' => $totalCollectedVnd,
                'total_payment_vouchers' => $totalPaymentVouchersVnd,
                'cash_payment_vouchers' => $cashPaymentVouchersVnd,
                'net_cash_in_out' => $totalCollectedVnd - $totalPaymentVouchersVnd,
                'net_physical_cash' => $collectedByMethod['cash']['total'] - $cashPaymentVouchersVnd,
            ],
            'collected_by_method' => $collectedByMethod,
            'debt_collections' => $debtCollectionsList,
            'payment_vouchers' => $paymentVouchersList,
        ];
    }

    /**
     * 2. Báo cáo bán hàng theo 5 chiều: time (day/month), product, category, staff, customer.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function salesReport(array $filters = []): array
    {
        $range = $this->resolveDateRange(
            isset($filters['start_date']) ? (string) $filters['start_date'] : null,
            isset($filters['end_date']) ? (string) $filters['end_date'] : null
        );
        $start = $range['start'];
        $end = $range['end'];

        $groupBy = isset($filters['group_by']) ? trim((string) $filters['group_by']) : 'time';
        if (!array_key_exists($groupBy, self::SALES_GROUP_BY_OPTIONS)) {
            $groupBy = 'time';
        }

        $interval = isset($filters['interval']) && $filters['interval'] === 'month' ? 'month' : 'day';

        $rows = match ($groupBy) {
            'product' => $this->buildSalesByProductRows($start, $end),
            'category' => $this->buildSalesByCategoryRows($start, $end),
            'staff' => $this->buildSalesByStaffRows($start, $end),
            'customer' => $this->buildSalesByCustomerRows($start, $end),
            default => $this->buildSalesByTimeRows($start, $end, $interval),
        };

        $totals = [
            'orders_count' => 0,
            'sold_qty' => 0,
            'returned_qty' => 0,
            'net_qty' => 0,
            'gross_revenue' => 0,
            'discount_amount' => 0,
            'return_amount' => 0,
            'net_revenue' => 0,
        ];

        foreach ($rows as $r) {
            $totals['orders_count'] += (int) ($r['orders_count'] ?? 0);
            $totals['sold_qty'] += (int) ($r['sold_qty'] ?? 0);
            $totals['returned_qty'] += (int) ($r['returned_qty'] ?? 0);
            $totals['net_qty'] += (int) ($r['net_qty'] ?? 0);
            $totals['gross_revenue'] += (int) ($r['gross_revenue'] ?? 0);
            $totals['discount_amount'] += (int) ($r['discount_amount'] ?? 0);
            $totals['return_amount'] += (int) ($r['return_amount'] ?? 0);
            $totals['net_revenue'] += (int) ($r['net_revenue'] ?? 0);
        }

        return [
            'filters' => [
                'start_date' => $range['start_date'],
                'end_date' => $range['end_date'],
                'group_by' => $groupBy,
                'interval' => $interval,
            ],
            'group_by_label' => self::SALES_GROUP_BY_OPTIONS[$groupBy],
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * 3. Báo cáo lãi lỗ (Profit & Loss Statement).
     *
     * Formula:
     *   Doanh thu thuần = Doanh thu bán Completed − Trả hàng bán Completed
     *   Giá vốn hàng bán thuần = COGS xuất bán (sale_details.cost_price * quantity) − Giá vốn hàng bán bị trả
     *   Lãi gộp = Doanh thu thuần − Giá vốn hàng bán thuần
     *   Chi phí hoạt động = Phiếu chi Sổ quỹ có affects_pnl = true (loại trừ chi nhập hàng PURCHASE_PAYMENT
     *                       và chi hoàn tiền khách trả hàng CUSTOMER_REFUND để không trừ trùng!)
     *   Thu nhập khác = Phiếu thu Sổ quỹ có affects_pnl = true (loại trừ thu bán hàng SALE_RECEIPT
     *                   và thu hoàn tiền NCC SUPPLIER_REFUND)
     *   Lãi ròng = Lãi gộp − Chi phí hoạt động + Thu nhập khác
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function profitLossReport(array $filters = []): array
    {
        $range = $this->resolveDateRange(
            isset($filters['start_date']) ? (string) $filters['start_date'] : null,
            isset($filters['end_date']) ? (string) $filters['end_date'] : null
        );
        $start = $range['start'];
        $end = $range['end'];

        $salesStats = DB::table('sales')
            ->where('status', 'Completed')
            ->whereBetween('date', [$start, $end])
            ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(total_amount), 0) as sales_cents, COALESCE(SUM(discount_amount), 0) as discount_cents')
            ->first();

        $salesCount = (int) ($salesStats->sales_count ?? 0);
        $grossSalesCents = (int) ($salesStats->sales_cents ?? 0);
        $orderDiscountsVnd = (int) round(((int) ($salesStats->discount_cents ?? 0)) / 100);

        $returnsCount = 0;
        $salesReturnsCents = 0;
        if (Schema::hasTable('sale_returns')) {
            $retStats = DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereBetween('date', [$start, $end])
                ->selectRaw('COUNT(*) as returns_count, COALESCE(SUM(total_amount), 0) as return_cents')
                ->first();

            $returnsCount = (int) ($retStats->returns_count ?? 0);
            $salesReturnsCents = (int) ($retStats->return_cents ?? 0);
        }

        $grossSalesRevenueVnd = (int) round($grossSalesCents / 100);
        $salesReturnsVnd = (int) round($salesReturnsCents / 100);
        $netRevenueVnd = $grossSalesRevenueVnd - $salesReturnsVnd;

        // Net COGS from sale_details.cost_price minus returned items COGS
        $soldCogsCents = $this->sumSoldCogsCents($start, $end);
        $returnedCogsCents = $this->sumReturnedCogsCents($start, $end);
        $soldCogsVnd = (int) round($soldCogsCents / 100);
        $returnedCogsVnd = (int) round($returnedCogsCents / 100);
        $netCogsVnd = $soldCogsVnd - $returnedCogsVnd;

        $grossProfitVnd = $netRevenueVnd - $netCogsVnd;

        // Operating Expenses & Other Income from Cashbook (affects_pnl = true, excluding inventory & sales/refund vouchers)
        $operatingExpensesByType = [];
        $operatingExpensesTotalVnd = 0;
        $otherIncomeByType = [];
        $otherIncomeTotalVnd = 0;

        if (Schema::hasTable('cash_vouchers') && Schema::hasTable('cash_voucher_types')) {
            $excludedExpenseTypeCodes = [
                CashVoucherType::CODE_PURCHASE_PAYMENT,
                CashVoucherType::CODE_SUPPLIER_DEBT_PAYMENT,
                CashVoucherType::CODE_CUSTOMER_REFUND,
                CashVoucherType::CODE_INTERNAL_TRANSFER_OUT,
            ];
            $excludedExpenseMorphs = [
                (new PurchasePayment())->getMorphClass(),
                (new Purchase())->getMorphClass(),
                (new SaleReturnPayment())->getMorphClass(),
                (new SaleReturn())->getMorphClass(),
            ];

            $expenseRows = DB::table('cash_vouchers as cv')
                ->join('cash_voucher_types as cvt', 'cvt.id', '=', 'cv.type_id')
                ->whereNull('cv.deleted_at')
                ->whereNull('cv.transfer_pair_id')
                ->where('cv.kind', CashVoucher::KIND_PAYMENT)
                ->where('cv.affects_pnl', true)
                ->whereNotIn('cvt.code', $excludedExpenseTypeCodes)
                ->where(function ($q) use ($excludedExpenseMorphs) {
                    $q->whereNull('cv.reference_type')
                        ->orWhereNotIn('cv.reference_type', $excludedExpenseMorphs);
                })
                ->whereBetween('cv.voucher_date', [$start, $end])
                ->selectRaw('cvt.code as type_code, cvt.name as type_name, COUNT(cv.id) as vouchers_count, COALESCE(SUM(cv.amount), 0) as total_cents')
                ->groupBy('cvt.code', 'cvt.name')
                ->orderByDesc('total_cents')
                ->get();

            foreach ($expenseRows as $eRow) {
                $amtVnd = (int) round(((int) $eRow->total_cents) / 100);
                if ($amtVnd <= 0) {
                    continue;
                }
                $operatingExpensesTotalVnd += $amtVnd;
                $operatingExpensesByType[] = [
                    'type_code' => (string) $eRow->type_code,
                    'type_name' => (string) $eRow->type_name,
                    'vouchers_count' => (int) $eRow->vouchers_count,
                    'amount' => $amtVnd,
                ];
            }

            $excludedIncomeTypeCodes = [
                CashVoucherType::CODE_SALE_RECEIPT,
                CashVoucherType::CODE_CUSTOMER_DEBT_COLLECTION,
                CashVoucherType::CODE_SUPPLIER_REFUND,
                CashVoucherType::CODE_CAPITAL_CONTRIBUTION,
                CashVoucherType::CODE_INTERNAL_TRANSFER_IN,
            ];
            $excludedIncomeMorphs = [
                (new SalePayment())->getMorphClass(),
                (new Sale())->getMorphClass(),
                (new PurchaseReturnPayment())->getMorphClass(),
                (new PurchaseReturn())->getMorphClass(),
            ];

            $incomeRows = DB::table('cash_vouchers as cv')
                ->join('cash_voucher_types as cvt', 'cvt.id', '=', 'cv.type_id')
                ->whereNull('cv.deleted_at')
                ->whereNull('cv.transfer_pair_id')
                ->where('cv.kind', CashVoucher::KIND_RECEIPT)
                ->where('cv.affects_pnl', true)
                ->whereNotIn('cvt.code', $excludedIncomeTypeCodes)
                ->where(function ($q) use ($excludedIncomeMorphs) {
                    $q->whereNull('cv.reference_type')
                        ->orWhereNotIn('cv.reference_type', $excludedIncomeMorphs);
                })
                ->whereBetween('cv.voucher_date', [$start, $end])
                ->selectRaw('cvt.code as type_code, cvt.name as type_name, COUNT(cv.id) as vouchers_count, COALESCE(SUM(cv.amount), 0) as total_cents')
                ->groupBy('cvt.code', 'cvt.name')
                ->orderByDesc('total_cents')
                ->get();

            foreach ($incomeRows as $iRow) {
                $amtVnd = (int) round(((int) $iRow->total_cents) / 100);
                if ($amtVnd <= 0) {
                    continue;
                }
                $otherIncomeTotalVnd += $amtVnd;
                $otherIncomeByType[] = [
                    'type_code' => (string) $iRow->type_code,
                    'type_name' => (string) $iRow->type_name,
                    'vouchers_count' => (int) $iRow->vouchers_count,
                    'amount' => $amtVnd,
                ];
            }
        }

        $netProfitVnd = $grossProfitVnd - $operatingExpensesTotalVnd + $otherIncomeTotalVnd;

        $grossMarginPercent = $netRevenueVnd > 0
            ? round(($grossProfitVnd / $netRevenueVnd) * 100, 2)
            : 0.0;

        $netMarginPercent = $netRevenueVnd > 0
            ? round(($netProfitVnd / $netRevenueVnd) * 100, 2)
            : 0.0;

        return [
            'filters' => [
                'start_date' => $range['start_date'],
                'end_date' => $range['end_date'],
            ],
            'statement' => [
                'sales_count' => $salesCount,
                'returns_count' => $returnsCount,
                'order_discounts' => $orderDiscountsVnd,
                'gross_sales_revenue' => $grossSalesRevenueVnd,
                'sales_returns' => $salesReturnsVnd,
                'net_revenue' => $netRevenueVnd,
                'sold_cogs' => $soldCogsVnd,
                'returned_cogs' => $returnedCogsVnd,
                'net_cogs' => $netCogsVnd,
                'gross_profit' => $grossProfitVnd,
                'gross_margin_percent' => $grossMarginPercent,
                'operating_expenses_total' => $operatingExpensesTotalVnd,
                'operating_expenses_by_type' => $operatingExpensesByType,
                'other_income_total' => $otherIncomeTotalVnd,
                'other_income_by_type' => $otherIncomeByType,
                'net_profit' => $netProfitVnd,
                'net_margin_percent' => $netMarginPercent,
            ],
        ];
    }

    /**
     * 4. Báo cáo xuất nhập tồn (Inventory Movement Report) computed directly from stock_movements ledger.
     * Masks unit_cost and closing_value strictly when $canViewCost === false.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function inventoryMovementReport(array $filters = [], bool $canViewCost = true): array
    {
        $range = $this->resolveDateRange(
            isset($filters['start_date']) ? (string) $filters['start_date'] : null,
            isset($filters['end_date']) ? (string) $filters['end_date'] : null
        );
        $start = $range['start'];
        $end = $range['end'];

        $categoryId = !empty($filters['category_id']) ? (int) $filters['category_id'] : null;
        $keyword = isset($filters['q']) ? trim((string) $filters['q']) : '';

        $movementsSub = DB::table('stock_movements')
            ->where('created_at', '<=', $end)
            ->selectRaw('
                product_id,
                COALESCE(SUM(CASE WHEN created_at < ? THEN quantity ELSE 0 END), 0) as opening_qty,
                COALESCE(SUM(CASE WHEN created_at >= ? AND quantity > 0 THEN quantity ELSE 0 END), 0) as in_qty,
                COALESCE(SUM(CASE WHEN created_at >= ? AND quantity < 0 THEN ABS(quantity) ELSE 0 END), 0) as out_qty
            ', [$start, $start, $start])
            ->groupBy('product_id');

        $productQuery = Product::without(['media'])
            ->leftJoin('categories as c', 'c.id', '=', 'products.category_id')
            ->leftJoinSub($movementsSub, 'sm_agg', function ($join) {
                $join->on('sm_agg.product_id', '=', 'products.id');
            })
            ->select([
                'products.id',
                'products.product_code',
                'products.product_barcode',
                'products.product_name',
                'products.product_unit',
                'products.product_cost',
                'products.product_price',
                'c.category_name',
                DB::raw('COALESCE(sm_agg.opening_qty, 0) as opening_qty'),
                DB::raw('COALESCE(sm_agg.in_qty, 0) as in_qty'),
                DB::raw('COALESCE(sm_agg.out_qty, 0) as out_qty'),
            ])
            ->orderBy('products.product_name')
            ->orderBy('products.id');

        if ($categoryId !== null) {
            $productQuery->where('products.category_id', $categoryId);
        }

        if ($keyword !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $productQuery->where(function ($sub) use ($escaped) {
                $sub->where('products.product_name', 'like', '%' . $escaped . '%')
                    ->orWhere('products.product_code', 'like', '%' . $escaped . '%')
                    ->orWhere('products.product_barcode', 'like', '%' . $escaped . '%');
            });
        }

        $products = $productQuery->get();

        $rows = [];
        $totals = [
            'opening_qty' => 0,
            'in_qty' => 0,
            'out_qty' => 0,
            'closing_qty' => 0,
        ];
        if ($canViewCost) {
            $totals['closing_value'] = 0;
        }

        foreach ($products as $prod) {
            $openingQty = (int) $prod->opening_qty;
            $inQty = (int) $prod->in_qty;
            $outQty = (int) $prod->out_qty;
            $closingQty = $openingQty + $inQty - $outQty;

            $row = [
                'product_id' => (int) $prod->id,
                'product_code' => (string) ($prod->product_code ?? ''),
                'product_name' => (string) $prod->product_name,
                'category_name' => (string) ($prod->category_name ?: 'Chưa phân loại'),
                'unit_name' => (string) ($prod->product_unit ?: 'Cái'),
                'opening_qty' => $openingQty,
                'in_qty' => $inQty,
                'out_qty' => $outQty,
                'closing_qty' => $closingQty,
            ];

            if ($canViewCost) {
                // Note: Product entity has getProductCostAttribute dividing raw BIGINT×100 by 100
                $unitCostVnd = max(0, (int) round((float) $prod->product_cost));
                $closingValueVnd = $closingQty * $unitCostVnd;
                $row['unit_cost'] = $unitCostVnd;
                $row['closing_value'] = $closingValueVnd;
                $totals['closing_value'] += $closingValueVnd;
            }

            $totals['opening_qty'] += $openingQty;
            $totals['in_qty'] += $inQty;
            $totals['out_qty'] += $outQty;
            $totals['closing_qty'] += $closingQty;

            $rows[] = $row;
        }

        return [
            'can_view_cost' => $canViewCost,
            'filters' => [
                'start_date' => $range['start_date'],
                'end_date' => $range['end_date'],
                'category_id' => $categoryId,
                'q' => $keyword,
            ],
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildSalesByTimeRows(Carbon $start, Carbon $end, string $interval): array
    {
        $dateExpr = $interval === 'month'
            ? "DATE_FORMAT(date, '%Y-%m')"
            : 'DATE(date)';

        $salesByPeriod = DB::table('sales')
            ->where('status', 'Completed')
            ->whereBetween('date', [$start, $end])
            ->selectRaw("
                {$dateExpr} as period_key,
                COUNT(*) as orders_count,
                COALESCE(SUM(total_amount), 0) as sales_cents,
                COALESCE(SUM(discount_amount), 0) as discount_cents
            ")
            ->groupBy(DB::raw($dateExpr))
            ->orderBy(DB::raw($dateExpr))
            ->get()
            ->keyBy('period_key');

        $returnsByPeriod = Schema::hasTable('sale_returns')
            ? DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereBetween('date', [$start, $end])
                ->selectRaw("{$dateExpr} as period_key, COALESCE(SUM(total_amount), 0) as return_cents")
                ->groupBy(DB::raw($dateExpr))
                ->get()
                ->keyBy('period_key')
            : collect();

        $allKeys = $salesByPeriod->keys()->merge($returnsByPeriod->keys())->unique()->sort()->values();

        $rows = [];
        foreach ($allKeys as $pKey) {
            $sRow = $salesByPeriod->get($pKey);
            $rRow = $returnsByPeriod->get($pKey);

            $grossVnd = (int) round(((int) ($sRow->sales_cents ?? 0)) / 100);
            $discVnd = (int) round(((int) ($sRow->discount_cents ?? 0)) / 100);
            $retVnd = (int) round(((int) ($rRow->return_cents ?? 0)) / 100);

            $label = $interval === 'month'
                ? Carbon::createFromFormat('Y-m', (string) $pKey)->format('m/Y')
                : Carbon::parse((string) $pKey)->format('d/m/Y');

            $rows[] = [
                'dimension_label' => $label,
                'period_key' => (string) $pKey,
                'orders_count' => (int) ($sRow->orders_count ?? 0),
                'gross_revenue' => $grossVnd,
                'discount_amount' => $discVnd,
                'return_amount' => $retVnd,
                'net_revenue' => $grossVnd - $retVnd,
            ];
        }

        return $rows;
    }

    /**
     * Allocate order-level discount across each sale's lines so product & category revenues sum to exact sale.total_amount.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function collectAllocatedSaleLines(Carbon $start, Carbon $end): Collection
    {
        if (!Schema::hasTable('sale_details') || !Schema::hasTable('sales')) {
            return collect();
        }

        $hasUnitRatio = Schema::hasColumn('sale_details', 'unit_ratio');
        $selectCols = [
            'sd.id',
            'sd.sale_id',
            'sd.product_id',
            'sd.product_name',
            'sd.product_code',
            'sd.quantity',
            'sd.sub_total',
            's.total_amount as sale_total_cents',
            'p.product_name as master_product_name',
            'p.product_code as master_product_code',
            'p.product_unit as master_product_unit',
            'p.category_id',
            'c.category_name',
        ];
        if ($hasUnitRatio) {
            $selectCols[] = 'sd.unit_ratio';
        }

        $rawLines = DB::table('sale_details as sd')
            ->join('sales as s', 's.id', '=', 'sd.sale_id')
            ->leftJoin('products as p', 'p.id', '=', 'sd.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('s.status', 'Completed')
            ->whereBetween('s.date', [$start, $end])
            ->orderBy('sd.sale_id')
            ->orderBy('sd.id')
            ->get($selectCols)
            ->groupBy('sale_id');

        $allocated = collect();

        foreach ($rawLines as $saleId => $saleLines) {
            $itemsSubtotalVnd = 0;
            $lastPositiveId = null;

            foreach ($saleLines as $line) {
                $lineSubVnd = max(0, (int) round(((int) $line->sub_total) / 100));
                $itemsSubtotalVnd += $lineSubVnd;
                if ($lineSubVnd > 0) {
                    $lastPositiveId = (int) $line->id;
                }
            }

            $saleTotalVnd = max(0, (int) round(((int) $saleLines->first()->sale_total_cents) / 100));
            $effectiveOrderDiscVnd = max(0, $itemsSubtotalVnd - $saleTotalVnd);
            $allocatedDiscSoFar = 0;

            foreach ($saleLines as $line) {
                $lid = (int) $line->id;
                $lineSubVnd = max(0, (int) round(((int) $line->sub_total) / 100));

                if ($itemsSubtotalVnd <= 0 || $lineSubVnd <= 0 || $effectiveOrderDiscVnd <= 0) {
                    $allocDisc = 0;
                } elseif ($lid === $lastPositiveId) {
                    $allocDisc = max(0, $effectiveOrderDiscVnd - $allocatedDiscSoFar);
                } else {
                    $allocDisc = min($lineSubVnd, max(0, (int) round($effectiveOrderDiscVnd * $lineSubVnd / $itemsSubtotalVnd)));
                    $allocatedDiscSoFar += $allocDisc;
                }

                $ratio = $hasUnitRatio ? max(1, (int) ($line->unit_ratio ?? 1)) : 1;

                $allocated->push([
                    'sale_id' => (int) $saleId,
                    'product_id' => $line->product_id ? (int) $line->product_id : 0,
                    'product_name' => (string) ($line->master_product_name ?: $line->product_name ?: 'Sản phẩm'),
                    'product_code' => (string) ($line->master_product_code ?: $line->product_code ?: ''),
                    'unit_name' => (string) ($line->master_product_unit ?: 'Cái'),
                    'category_id' => $line->category_id ? (int) $line->category_id : 0,
                    'category_name' => (string) ($line->category_name ?: 'Chưa phân loại'),
                    'base_qty' => ((int) $line->quantity) * $ratio,
                    'discount_vnd' => $allocDisc,
                    'net_sale_line_vnd' => max(0, $lineSubVnd - $allocDisc),
                ]);
            }
        }

        return $allocated;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildSalesByProductRows(Carbon $start, Carbon $end): array
    {
        $allocatedLines = $this->collectAllocatedSaleLines($start, $end);

        $returnsByProduct = collect();
        if (Schema::hasTable('sale_return_details') && Schema::hasTable('sale_returns')) {
            $hasRetRatio = Schema::hasColumn('sale_return_details', 'unit_ratio');
            $retQtyExpr = $hasRetRatio
                ? 'srd.quantity * GREATEST(1, COALESCE(srd.unit_ratio, 1))'
                : 'srd.quantity';

            $returnsByProduct = DB::table('sale_return_details as srd')
                ->join('sale_returns as sr', 'sr.id', '=', 'srd.sale_return_id')
                ->leftJoin('products as p', 'p.id', '=', 'srd.product_id')
                ->where('sr.status', 'Completed')
                ->whereBetween('sr.date', [$start, $end])
                ->selectRaw("
                    COALESCE(srd.product_id, 0) as product_group_id,
                    COALESCE(MAX(p.product_name), MAX(srd.product_name)) as product_name,
                    COALESCE(MAX(p.product_code), MAX(srd.product_code)) as product_code,
                    COALESCE(MAX(p.product_unit), 'Cái') as unit_name,
                    COALESCE(SUM({$retQtyExpr}), 0) as returned_qty,
                    COALESCE(SUM(srd.sub_total), 0) as return_cents
                ")
                ->groupBy(DB::raw('COALESCE(srd.product_id, 0)'))
                ->get()
                ->keyBy('product_group_id');
        }

        $groupedSales = $allocatedLines->groupBy('product_id');
        $allProductIds = $groupedSales->keys()->merge($returnsByProduct->keys())->unique();

        $rows = [];
        foreach ($allProductIds as $pid) {
            $pLines = $groupedSales->get($pid, collect());
            $rRow = $returnsByProduct->get($pid);

            $firstLine = $pLines->first();
            $soldQty = (int) $pLines->sum('base_qty');
            $grossRevVnd = (int) $pLines->sum('net_sale_line_vnd');
            $discVnd = (int) $pLines->sum('discount_vnd');
            $ordersCount = $pLines->pluck('sale_id')->unique()->count();

            $retQty = (int) ($rRow->returned_qty ?? 0);
            $retVnd = (int) round(((int) ($rRow->return_cents ?? 0)) / 100);

            $rows[] = [
                'product_id' => ((int) $pid) > 0 ? (int) $pid : null,
                'product_code' => $firstLine ? $firstLine['product_code'] : (string) ($rRow->product_code ?? ''),
                'dimension_label' => $firstLine ? $firstLine['product_name'] : (string) ($rRow->product_name ?? 'Sản phẩm'),
                'unit_name' => $firstLine ? $firstLine['unit_name'] : (string) ($rRow->unit_name ?? 'Cái'),
                'orders_count' => $ordersCount,
                'sold_qty' => $soldQty,
                'returned_qty' => $retQty,
                'net_qty' => $soldQty - $retQty,
                'gross_revenue' => $grossRevVnd,
                'discount_amount' => $discVnd,
                'return_amount' => $retVnd,
                'net_revenue' => $grossRevVnd - $retVnd,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['net_revenue'] <=> $a['net_revenue']);

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildSalesByCategoryRows(Carbon $start, Carbon $end): array
    {
        $allocatedLines = $this->collectAllocatedSaleLines($start, $end);

        $returnsByCategory = collect();
        if (Schema::hasTable('sale_return_details') && Schema::hasTable('sale_returns')) {
            $hasRetRatio = Schema::hasColumn('sale_return_details', 'unit_ratio');
            $retQtyExpr = $hasRetRatio
                ? 'srd.quantity * GREATEST(1, COALESCE(srd.unit_ratio, 1))'
                : 'srd.quantity';

            $returnsByCategory = DB::table('sale_return_details as srd')
                ->join('sale_returns as sr', 'sr.id', '=', 'srd.sale_return_id')
                ->leftJoin('products as p', 'p.id', '=', 'srd.product_id')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->where('sr.status', 'Completed')
                ->whereBetween('sr.date', [$start, $end])
                ->selectRaw("
                    COALESCE(p.category_id, 0) as category_group_id,
                    COALESCE(MAX(c.category_name), 'Chưa phân loại') as category_name,
                    COALESCE(SUM({$retQtyExpr}), 0) as returned_qty,
                    COALESCE(SUM(srd.sub_total), 0) as return_cents
                ")
                ->groupBy(DB::raw('COALESCE(p.category_id, 0)'))
                ->get()
                ->keyBy('category_group_id');
        }

        $groupedSales = $allocatedLines->groupBy('category_id');
        $allCatIds = $groupedSales->keys()->merge($returnsByCategory->keys())->unique();

        $rows = [];
        foreach ($allCatIds as $cid) {
            $cLines = $groupedSales->get($cid, collect());
            $rRow = $returnsByCategory->get($cid);

            $firstLine = $cLines->first();
            $soldQty = (int) $cLines->sum('base_qty');
            $grossRevVnd = (int) $cLines->sum('net_sale_line_vnd');
            $discVnd = (int) $cLines->sum('discount_vnd');
            $ordersCount = $cLines->pluck('sale_id')->unique()->count();

            $retQty = (int) ($rRow->returned_qty ?? 0);
            $retVnd = (int) round(((int) ($rRow->return_cents ?? 0)) / 100);

            $rows[] = [
                'category_id' => ((int) $cid) > 0 ? (int) $cid : null,
                'dimension_label' => $firstLine ? $firstLine['category_name'] : (string) ($rRow->category_name ?? 'Chưa phân loại'),
                'orders_count' => $ordersCount,
                'sold_qty' => $soldQty,
                'returned_qty' => $retQty,
                'net_qty' => $soldQty - $retQty,
                'gross_revenue' => $grossRevVnd,
                'discount_amount' => $discVnd,
                'return_amount' => $retVnd,
                'net_revenue' => $grossRevVnd - $retVnd,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['net_revenue'] <=> $a['net_revenue']);

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildSalesByStaffRows(Carbon $start, Carbon $end): array
    {
        $salesByStaff = DB::table('sales as s')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->where('s.status', 'Completed')
            ->whereBetween('s.date', [$start, $end])
            ->selectRaw("
                COALESCE(s.user_id, 0) as staff_id,
                COALESCE(MAX(u.name), 'Hệ thống / Chưa gán') as staff_name,
                COUNT(s.id) as orders_count,
                COALESCE(SUM(s.total_amount), 0) as sales_cents,
                COALESCE(SUM(s.discount_amount), 0) as discount_cents
            ")
            ->groupBy(DB::raw('COALESCE(s.user_id, 0)'))
            ->get()
            ->keyBy('staff_id');

        $returnsByStaff = collect();
        if (Schema::hasTable('sale_returns')) {
            $returnsByStaff = DB::table('sale_returns as sr')
                ->leftJoin('sales as orig_s', 'orig_s.id', '=', 'sr.sale_id')
                ->leftJoin('users as u', 'u.id', '=', DB::raw('COALESCE(sr.user_id, orig_s.user_id)'))
                ->where('sr.status', 'Completed')
                ->whereBetween('sr.date', [$start, $end])
                ->selectRaw("
                    COALESCE(sr.user_id, orig_s.user_id, 0) as staff_id,
                    COALESCE(MAX(u.name), 'Hệ thống / Chưa gán') as staff_name,
                    COALESCE(SUM(sr.total_amount), 0) as return_cents
                ")
                ->groupBy(DB::raw('COALESCE(sr.user_id, orig_s.user_id, 0)'))
                ->get()
                ->keyBy('staff_id');
        }

        $allStaffIds = $salesByStaff->keys()->merge($returnsByStaff->keys())->unique();

        $rows = [];
        foreach ($allStaffIds as $uid) {
            $sRow = $salesByStaff->get($uid);
            $rRow = $returnsByStaff->get($uid);

            $grossVnd = (int) round(((int) ($sRow->sales_cents ?? 0)) / 100);
            $discVnd = (int) round(((int) ($sRow->discount_cents ?? 0)) / 100);
            $retVnd = (int) round(((int) ($rRow->return_cents ?? 0)) / 100);

            $rows[] = [
                'user_id' => ((int) $uid) > 0 ? (int) $uid : null,
                'dimension_label' => (string) ($sRow->staff_name ?? $rRow->staff_name ?? 'Hệ thống / Chưa gán'),
                'orders_count' => (int) ($sRow->orders_count ?? 0),
                'gross_revenue' => $grossVnd,
                'discount_amount' => $discVnd,
                'return_amount' => $retVnd,
                'net_revenue' => $grossVnd - $retVnd,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['net_revenue'] <=> $a['net_revenue']);

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildSalesByCustomerRows(Carbon $start, Carbon $end): array
    {
        $salesByCustomer = DB::table('sales as s')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.status', 'Completed')
            ->whereBetween('s.date', [$start, $end])
            ->selectRaw("
                COALESCE(s.customer_id, 0) as customer_group_id,
                COALESCE(MAX(c.customer_name), MAX(s.customer_name), 'Khách lẻ') as customer_name,
                COALESCE(MAX(c.customer_phone), '') as customer_phone,
                COUNT(s.id) as orders_count,
                COALESCE(SUM(s.total_amount), 0) as sales_cents,
                COALESCE(SUM(s.discount_amount), 0) as discount_cents
            ")
            ->groupBy(DB::raw('COALESCE(s.customer_id, 0)'))
            ->get()
            ->keyBy('customer_group_id');

        $returnsByCustomer = collect();
        if (Schema::hasTable('sale_returns')) {
            $returnsByCustomer = DB::table('sale_returns as sr')
                ->leftJoin('customers as c', 'c.id', '=', 'sr.customer_id')
                ->where('sr.status', 'Completed')
                ->whereBetween('sr.date', [$start, $end])
                ->selectRaw("
                    COALESCE(sr.customer_id, 0) as customer_group_id,
                    COALESCE(MAX(c.customer_name), MAX(sr.customer_name), 'Khách lẻ') as customer_name,
                    COALESCE(MAX(c.customer_phone), '') as customer_phone,
                    COALESCE(SUM(sr.total_amount), 0) as return_cents
                ")
                ->groupBy(DB::raw('COALESCE(sr.customer_id, 0)'))
                ->get()
                ->keyBy('customer_group_id');
        }

        $allCustIds = $salesByCustomer->keys()->merge($returnsByCustomer->keys())->unique();

        $rows = [];
        foreach ($allCustIds as $cid) {
            $sRow = $salesByCustomer->get($cid);
            $rRow = $returnsByCustomer->get($cid);

            $grossVnd = (int) round(((int) ($sRow->sales_cents ?? 0)) / 100);
            $discVnd = (int) round(((int) ($sRow->discount_cents ?? 0)) / 100);
            $retVnd = (int) round(((int) ($rRow->return_cents ?? 0)) / 100);

            $rows[] = [
                'customer_id' => ((int) $cid) > 0 ? (int) $cid : null,
                'dimension_label' => (string) ($sRow->customer_name ?? $rRow->customer_name ?? 'Khách lẻ'),
                'customer_phone' => (string) ($sRow->customer_phone ?? $rRow->customer_phone ?? ''),
                'orders_count' => (int) ($sRow->orders_count ?? 0),
                'gross_revenue' => $grossVnd,
                'discount_amount' => $discVnd,
                'return_amount' => $retVnd,
                'net_revenue' => $grossVnd - $retVnd,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['net_revenue'] <=> $a['net_revenue']);

        return $rows;
    }

    private function sumSoldCogsCents(Carbon $start, Carbon $end): int
    {
        if (!Schema::hasTable('sale_details') || !Schema::hasTable('sales')) {
            return 0;
        }

        $hasUnitRatio = Schema::hasColumn('sale_details', 'unit_ratio');
        $costExpr = $hasUnitRatio
            ? 'CASE WHEN sd.cost_price > 0 THEN sd.cost_price ELSE COALESCE(p.product_cost, 0) * GREATEST(1, COALESCE(sd.unit_ratio, 1)) END'
            : 'CASE WHEN sd.cost_price > 0 THEN sd.cost_price ELSE COALESCE(p.product_cost, 0) END';

        $row = DB::table('sale_details as sd')
            ->join('sales as s', 's.id', '=', 'sd.sale_id')
            ->leftJoin('products as p', 'p.id', '=', 'sd.product_id')
            ->where('s.status', 'Completed')
            ->whereBetween('s.date', [$start, $end])
            ->selectRaw("COALESCE(SUM(sd.quantity * ({$costExpr})), 0) as cogs_cents")
            ->first();

        return (int) ($row->cogs_cents ?? 0);
    }

    private function sumReturnedCogsCents(Carbon $start, Carbon $end): int
    {
        if (!Schema::hasTable('sale_return_details') || !Schema::hasTable('sale_returns')) {
            return 0;
        }

        $hasRetUnitRatio = Schema::hasColumn('sale_return_details', 'unit_ratio');
        $hasSaleDetailFk = Schema::hasColumn('sale_return_details', 'sale_detail_id');

        $fallbackRetExpr = $hasRetUnitRatio
            ? 'COALESCE(p.product_cost, 0) * GREATEST(1, COALESCE(srd.unit_ratio, 1))'
            : 'COALESCE(p.product_cost, 0)';

        $query = DB::table('sale_return_details as srd')
            ->join('sale_returns as sr', 'sr.id', '=', 'srd.sale_return_id')
            ->leftJoin('products as p', 'p.id', '=', 'srd.product_id')
            ->where('sr.status', 'Completed')
            ->whereBetween('sr.date', [$start, $end]);

        if ($hasSaleDetailFk) {
            $query->leftJoin('sale_details as sd', 'sd.id', '=', 'srd.sale_detail_id');
            $retCostExpr = "CASE WHEN sd.id IS NOT NULL AND sd.cost_price > 0 THEN sd.cost_price ELSE {$fallbackRetExpr} END";
        } else {
            $retCostExpr = $fallbackRetExpr;
        }

        $row = $query
            ->selectRaw("COALESCE(SUM(srd.quantity * ({$retCostExpr})), 0) as returned_cogs_cents")
            ->first();

        return (int) ($row->returned_cogs_cents ?? 0);
    }
}
