<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Product\Entities\Product;
use Modules\Setting\Entities\Setting;

class DashboardService
{
    public const CACHE_TTL_SECONDS = 60;

    public const CACHE_KEYS = [
        'dashboard:summary:profit',
        'dashboard:summary:profit_no_stats',
        'dashboard:summary:stats_only',
        'dashboard:summary:no_profit',
        'dashboard:chart:7:profit',
        'dashboard:chart:7:no_profit',
        'dashboard:chart:30:profit',
        'dashboard:chart:30:no_profit',
    ];

    /**
     * Clear all cached dashboard summaries and chart payloads across role visibility tiers.
     */
    public static function clearCache(): void
    {
        foreach (self::CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }

    /**
     * Get cached dashboard summary data (60s TTL), strictly isolated by cost/profit & total-stats visibility permissions.
     *
     * @return array<string, mixed>
     */
    public function getSummary(bool $canViewProfit, ?bool $canViewTotalStats = null): array
    {
        $effectiveTotalStats = $canViewTotalStats ?? $canViewProfit;
        $cacheKey = match (true) {
            $canViewProfit && $effectiveTotalStats => 'dashboard:summary:profit',
            $canViewProfit && !$effectiveTotalStats => 'dashboard:summary:profit_no_stats',
            !$canViewProfit && $effectiveTotalStats => 'dashboard:summary:stats_only',
            default => 'dashboard:summary:no_profit',
        };

        $wasCached = Cache::has($cacheKey);
        $summary = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($canViewProfit, $effectiveTotalStats): array {
            return $this->buildSummary($canViewProfit, null, $effectiveTotalStats);
        });

        if ($wasCached) {
            $summary['onboarding'] = $this->buildOnboardingChecklist();
        }

        return $summary;
    }

    /**
     * Get cached chart data for the last 7 or 30 days (60s TTL), strictly isolated by cost/profit permission.
     *
     * @return array<string, mixed>
     */
    public function getChartData(int $days, bool $canViewProfit): array
    {
        $normalizedDays = $days === 30 ? 30 : 7;
        $tier = $canViewProfit ? 'profit' : 'no_profit';
        $cacheKey = "dashboard:chart:{$normalizedDays}:{$tier}";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($normalizedDays, $canViewProfit): array {
            return $this->buildChartData($normalizedDays, $canViewProfit);
        });
    }

    /**
     * Build uncached dashboard summary data.
     *
     * @return array<string, mixed>
     */
    public function buildSummary(bool $canViewProfit, ?Carbon $referenceTime = null, ?bool $canViewTotalStats = null): array
    {
        $now = $referenceTime ? $referenceTime->copy() : now();
        $effectiveTotalStats = $canViewTotalStats ?? $canViewProfit;

        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();
        $yesterdayStart = $now->copy()->subDay()->startOfDay();
        $yesterdayEnd = $now->copy()->subDay()->endOfDay();

        $todayMetrics = $this->computeDayMetrics($todayStart, $todayEnd, $canViewProfit);
        $yesterdayMetrics = $this->computeDayMetrics($yesterdayStart, $yesterdayEnd, $canViewProfit);

        $todayCards = [
            'net_revenue' => self::buildComparisonCard(
                key: 'net_revenue',
                label: 'Doanh thu thuần',
                today: $todayMetrics['net_revenue'],
                yesterday: $yesterdayMetrics['net_revenue'],
                isCurrency: true,
                icon: 'bi-bar-chart-line',
                accent: 'primary'
            ),
            'orders_count' => self::buildComparisonCard(
                key: 'orders_count',
                label: 'Số đơn hàng',
                today: $todayMetrics['orders_count'],
                yesterday: $yesterdayMetrics['orders_count'],
                isCurrency: false,
                icon: 'bi-receipt',
                accent: 'info'
            ),
        ];

        if ($canViewProfit) {
            $todayCards['gross_profit'] = self::buildComparisonCard(
                key: 'gross_profit',
                label: 'Lãi gộp',
                today: (int) $todayMetrics['gross_profit'],
                yesterday: (int) $yesterdayMetrics['gross_profit'],
                isCurrency: true,
                icon: 'bi-graph-up-arrow',
                accent: 'success'
            );
        }

        $todayCards['cash_collected'] = self::buildComparisonCard(
            key: 'cash_collected',
            label: 'Tiền mặt thực thu',
            today: $todayMetrics['cash_collected'],
            yesterday: $yesterdayMetrics['cash_collected'],
            isCurrency: true,
            icon: 'bi-cash-stack',
            accent: 'warning'
        );

        $todayCards['new_customers'] = self::buildComparisonCard(
            key: 'new_customers',
            label: 'Khách hàng mới',
            today: $todayMetrics['new_customers'],
            yesterday: $yesterdayMetrics['new_customers'],
            isCurrency: false,
            icon: 'bi-person-plus',
            accent: 'dark'
        );

        $monthStart = $now->copy()->startOfMonth()->startOfDay();
        $monthEnd = $now->copy()->endOfMonth()->endOfDay();

        $topProducts = $this->queryTopProductsInPeriod($monthStart, $monthEnd, 10);
        $topCustomers = $this->queryTopCustomersInPeriod($monthStart, $monthEnd, 10);
        $attention = $this->queryAttentionAlerts($now);

        $taxThresholdWidget = $effectiveTotalStats
            ? $this->computeTaxRevenueThresholdWidget($now)
            : null;

        if ($taxThresholdWidget !== null) {
            $attention['tax_threshold'] = [
                'active' => in_array($taxThresholdWidget['level'], ['warning', 'danger'], true),
                'level' => $taxThresholdWidget['level'],
                'percent' => $taxThresholdWidget['percent'],
                'formatted_percent' => $taxThresholdWidget['formatted_percent'],
                'ytd_net_revenue' => $taxThresholdWidget['ytd_net_revenue'],
                'threshold_amount' => $taxThresholdWidget['threshold_amount'],
                'url' => $taxThresholdWidget['report_url'],
            ];
        }

        return [
            'can_view_profit' => $canViewProfit,
            'can_view_total_stats' => $effectiveTotalStats,
            'generated_at' => $now->format('d/m/Y H:i:s'),
            'month_label' => $now->format('m/Y'),
            'onboarding' => $this->buildOnboardingChecklist(),
            'today_cards' => $todayCards,
            'tax_threshold_widget' => $taxThresholdWidget,
            'top_products' => $topProducts,
            'top_customers' => $topCustomers,
            'attention' => $attention,
            'low_stock_count' => $attention['stock']['low_stock_count'],
            'out_of_stock_count' => $attention['stock']['out_of_stock_count'],
        ];
    }

    /**
     * Build the 3-step "Bắt đầu" onboarding checklist from live store data (T36).
     *
     * @return array<string, mixed>
     */
    public function buildOnboardingChecklist(): array
    {
        $setting = Schema::hasTable('settings') ? Setting::without(['currency'])->first() : null;

        $companyName = trim((string) ($setting->company_name ?? ''));
        $companyEmail = trim((string) ($setting->company_email ?? ''));
        $companyPhone = trim((string) ($setting->company_phone ?? ''));
        $companyAddress = trim((string) ($setting->company_address ?? ''));
        $bankBin = trim((string) ($setting->bank_bin ?? ''));
        $bankAccountNo = preg_replace('/\s+/', '', (string) ($setting->bank_account_no ?? '')) ?? '';

        $hasBankAccount = $bankBin !== '' && $bankAccountNo !== '';

        $defaultNames = ['', 'triangle pos', 'nhà đòm pos', 'nha dom pos'];
        $defaultEmails = ['', 'company@test.com', 'company@nhadom.local'];
        $defaultPhones = ['', '012345678901', '0900000000'];
        $defaultAddresses = ['', 'tangail, bangladesh', 'tp. hồ chí minh', 'tp. ho chi minh'];

        $hasCustomStoreInfo = $setting !== null && (
            !in_array(mb_strtolower($companyName), $defaultNames, true)
            || !in_array(mb_strtolower($companyEmail), $defaultEmails, true)
            || !in_array($companyPhone, $defaultPhones, true)
            || !in_array(mb_strtolower($companyAddress), $defaultAddresses, true)
        );

        $step1Completed = $hasBankAccount || $hasCustomStoreInfo;
        $step2Completed = Schema::hasTable('products') && Product::without(['media'])->count() > 0;
        $step3Completed = Schema::hasTable('sales') && DB::table('sales')->where('status', 'Completed')->exists();

        $steps = [
            [
                'key' => 'store_info',
                'title' => 'Nhập thông tin cửa hàng và tài khoản nhận tiền',
                'description' => 'Cập nhật tên, địa chỉ, số điện thoại cửa hàng và tài khoản ngân hàng nhận VietQR.',
                'url' => url('/settings'),
                'action_label' => 'Thiết lập cửa hàng',
                'completed' => $step1Completed,
            ],
            [
                'key' => 'first_product',
                'title' => 'Thêm sản phẩm đầu tiên',
                'description' => 'Khai báo tên hàng, giá bán, mã vạch và tồn kho ban đầu để sẵn sàng bán hàng.',
                'url' => url('/products/create'),
                'action_label' => 'Thêm sản phẩm',
                'completed' => $step2Completed,
            ],
            [
                'key' => 'first_sale',
                'title' => 'Bán đơn hàng đầu tiên',
                'description' => 'Mở màn hình thu ngân POS, chọn sản phẩm vào giỏ và hoàn tất thanh toán đơn đầu tiên.',
                'url' => url('/app/pos'),
                'action_label' => 'Mở màn hình POS',
                'completed' => $step3Completed,
            ],
        ];

        $completedCount = collect($steps)->where('completed', true)->count();
        $totalCount = count($steps);
        $percent = (int) round(($completedCount / $totalCount) * 100);

        return [
            'steps' => $steps,
            'completed_count' => $completedCount,
            'total_count' => $totalCount,
            'progress_label' => "{$completedCount}/{$totalCount} bước hoàn thành",
            'percent' => $percent,
            'all_completed' => $completedCount === $totalCount,
        ];
    }

    /**
     * Compute YTD net revenue progress against user-configured tax_revenue_threshold (T30).
     * Returns null when threshold is not configured or <= 0.
     *
     * @return array<string, mixed>|null
     */
    public function computeTaxRevenueThresholdWidget(Carbon $now): ?array
    {
        if (!Schema::hasTable('settings') || !Schema::hasColumn('settings', 'tax_revenue_threshold')) {
            return null;
        }

        $setting = Setting::without(['currency'])->first();
        if ($setting === null) {
            return null;
        }

        $attrs = $setting->getAttributes();
        $rawThresholdCents = isset($attrs['tax_revenue_threshold']) && $attrs['tax_revenue_threshold'] !== null
            ? (int) $attrs['tax_revenue_threshold']
            : 0;

        $thresholdVnd = (int) round($rawThresholdCents / 100);
        if ($thresholdVnd <= 0) {
            return null;
        }

        $yearStart = $now->copy()->startOfYear()->startOfDay();
        $yearEnd = $now->copy()->endOfYear()->endOfDay();

        $salesCents = Schema::hasTable('sales')
            ? (int) DB::table('sales')
                ->where('status', 'Completed')
                ->whereBetween('date', [$yearStart, $yearEnd])
                ->sum('total_amount')
            : 0;

        $returnsCents = Schema::hasTable('sale_returns')
            ? (int) DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereBetween('date', [$yearStart, $yearEnd])
                ->sum('total_amount')
            : 0;

        $ytdNetRevenueVnd = (int) round(($salesCents - $returnsCents) / 100);

        if ($ytdNetRevenueVnd >= $thresholdVnd) {
            $level = 'danger';
            $badgeClass = 'danger';
            $barClass = 'bg-danger';
            $statusLabel = 'Đã đạt / vượt ngưỡng cấu hình';
        } elseif (($ytdNetRevenueVnd * 100) >= ($thresholdVnd * 80)) {
            $level = 'warning';
            $badgeClass = 'warning';
            $barClass = 'bg-warning';
            $statusLabel = 'Chạm mốc cảnh báo (>= 80% ngưỡng)';
        } else {
            $level = 'normal';
            $badgeClass = 'success';
            $barClass = 'bg-success';
            $statusLabel = 'Trong ngưỡng theo dõi';
        }

        $rawPercent = ($ytdNetRevenueVnd / $thresholdVnd) * 100.0;
        $percentRounded = round($rawPercent, 1);
        $progressWidth = min(100.0, max(0.0, $percentRounded));

        $absPercent = abs($percentRounded);
        $formattedPercent = (abs($absPercent - round($absPercent)) < 0.001
            ? number_format((int) round($percentRounded), 0, ',', '.')
            : number_format($percentRounded, 1, ',', '.')) . '%';

        return [
            'year' => (int) $now->format('Y'),
            'ytd_net_revenue' => $ytdNetRevenueVnd,
            'threshold_amount' => $thresholdVnd,
            'remaining_amount' => max(0, $thresholdVnd - $ytdNetRevenueVnd),
            'exceeded_amount' => max(0, $ytdNetRevenueVnd - $thresholdVnd),
            'percent' => $percentRounded,
            'formatted_percent' => $formattedPercent,
            'progress_width' => $progressWidth,
            'level' => $level,
            'badge_class' => $badgeClass,
            'bar_class' => $barClass,
            'status_label' => $statusLabel,
            'note' => !empty($attrs['tax_threshold_note']) ? (string) $attrs['tax_threshold_note'] : null,
            'disclaimer' => 'Số liệu ước tính tham khảo theo cấu hình của cửa hàng',
            'report_url' => \Illuminate\Support\Facades\Route::has('reports.tax-revenue')
                ? route('reports.tax-revenue', ['year' => (int) $now->format('Y')])
                : url('/reports/tax-revenue?year=' . (int) $now->format('Y')),
        ];
    }

    /**
     * Build comparison card metadata between Today and Yesterday.
     *
     * @return array<string, mixed>
     */
    public static function buildComparisonCard(
        string $key,
        string $label,
        int $today,
        int $yesterday,
        bool $isCurrency,
        string $icon = 'bi-bar-chart',
        string $accent = 'primary'
    ): array {
        $diff = $today - $yesterday;
        $direction = $diff >= 0 ? 'up' : 'down';
        $arrow = $diff >= 0 ? '↑' : '↓';

        if ($yesterday === 0) {
            if ($today > 0) {
                $percent = 100.0;
            } elseif ($today < 0) {
                $percent = -100.0;
            } else {
                $percent = 0.0;
            }
        } else {
            $percent = round((($today - $yesterday) / abs($yesterday)) * 100, 1);
        }

        $absPercent = abs($percent);
        $formattedAbs = abs($absPercent - round($absPercent)) < 0.001
            ? number_format((int) round($absPercent), 0, ',', '.')
            : number_format($absPercent, 1, ',', '.');

        $sign = $percent > 0 ? '+' : ($percent < 0 ? '-' : '');

        return [
            'key' => $key,
            'label' => $label,
            'today' => $today,
            'yesterday' => $yesterday,
            'diff' => $diff,
            'percent' => $percent,
            'formatted_percent' => $sign . $formattedAbs . '%',
            'direction' => $direction,
            'arrow' => $arrow,
            'is_currency' => $isCurrency,
            'icon' => $icon,
            'accent' => $accent,
        ];
    }

    /**
     * Compute single-day metrics in whole VND / counts.
     *
     * @return array<string, int|null>
     */
    public function computeDayMetrics(Carbon $start, Carbon $end, bool $canViewProfit): array
    {
        $salesRow = DB::table('sales')
            ->where('status', 'Completed')
            ->whereBetween('date', [$start, $end])
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(total_amount), 0) as sales_cents')
            ->first();

        $ordersCount = (int) ($salesRow->orders_count ?? 0);
        $salesCents = (int) ($salesRow->sales_cents ?? 0);

        $returnsCents = Schema::hasTable('sale_returns')
            ? (int) DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereBetween('date', [$start, $end])
                ->sum('total_amount')
            : 0;

        $netRevenueCents = $salesCents - $returnsCents;
        $netRevenueVnd = (int) round($netRevenueCents / 100);

        $grossProfitVnd = null;
        if ($canViewProfit) {
            $soldCogsCents = $this->sumSoldCogsCents($start, $end);
            $returnedCogsCents = $this->sumReturnedCogsCents($start, $end);
            $netCogsCents = $soldCogsCents - $returnedCogsCents;
            $grossProfitVnd = (int) round(($netRevenueCents - $netCogsCents) / 100);
        }

        $cashCollectedVnd = 0;
        if (Schema::hasTable('cash_vouchers') && Schema::hasTable('cash_accounts')) {
            $cashQuery = DB::table('cash_vouchers')
                ->join('cash_accounts', 'cash_accounts.id', '=', 'cash_vouchers.cash_account_id')
                ->whereNull('cash_vouchers.deleted_at')
                ->whereNull('cash_vouchers.transfer_pair_id')
                ->where('cash_accounts.type', CashAccount::TYPE_CASH)
                ->where('cash_vouchers.kind', CashVoucher::KIND_RECEIPT)
                ->whereBetween('cash_vouchers.voucher_date', [$start, $end]);

            if (Schema::hasTable('cash_voucher_types')) {
                $cashQuery->leftJoin('cash_voucher_types', 'cash_voucher_types.id', '=', 'cash_vouchers.type_id')
                    ->where(function ($q) {
                        $q->whereNull('cash_voucher_types.code')
                            ->orWhere('cash_voucher_types.code', '!=', CashVoucherType::CODE_INTERNAL_TRANSFER_IN);
                    });
            }

            $cashReceiptCents = (int) $cashQuery->sum('cash_vouchers.amount');
            $cashCollectedVnd = (int) round($cashReceiptCents / 100);
        }

        $newCustomers = Schema::hasTable('customers')
            ? (int) DB::table('customers')
                ->where('id', '!=', 1)
                ->whereBetween('created_at', [$start, $end])
                ->count()
            : 0;

        return [
            'net_revenue' => $netRevenueVnd,
            'orders_count' => $ordersCount,
            'gross_profit' => $grossProfitVnd,
            'cash_collected' => $cashCollectedVnd,
            'new_customers' => $newCustomers,
        ];
    }

    /**
     * Build 7-day or 30-day daily revenue & cashflow chart payload (ONLY_FULL_GROUP_BY compliant).
     *
     * @return array<string, mixed>
     */
    public function buildChartData(int $days, bool $canViewProfit, ?Carbon $referenceTime = null): array
    {
        $normalizedDays = $days === 30 ? 30 : 7;
        $now = $referenceTime ? $referenceTime->copy() : now();

        $startDate = $now->copy()->subDays($normalizedDays - 1)->startOfDay();
        $endDate = $now->copy()->endOfDay();

        $salesByDay = DB::table('sales')
            ->where('status', 'Completed')
            ->whereBetween('date', [$startDate, $endDate])
            ->selectRaw('DATE(date) as day_key, COUNT(*) as orders_count, COALESCE(SUM(total_amount), 0) as sales_cents')
            ->groupBy(DB::raw('DATE(date)'))
            ->orderBy(DB::raw('DATE(date)'))
            ->get()
            ->keyBy('day_key');

        $returnsByDay = Schema::hasTable('sale_returns')
            ? DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereBetween('date', [$startDate, $endDate])
                ->selectRaw('DATE(date) as day_key, COALESCE(SUM(total_amount), 0) as return_cents')
                ->groupBy(DB::raw('DATE(date)'))
                ->get()
                ->keyBy('day_key')
            : collect();

        $cashflowByDay = Schema::hasTable('cash_vouchers')
            ? DB::table('cash_vouchers')
                ->whereNull('deleted_at')
                ->whereNull('transfer_pair_id')
                ->whereBetween('voucher_date', [$startDate, $endDate])
                ->selectRaw("
                    DATE(voucher_date) as day_key,
                    COALESCE(SUM(CASE WHEN kind = 'receipt' THEN amount ELSE 0 END), 0) as receipt_cents,
                    COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE 0 END), 0) as payment_cents
                ")
                ->groupBy(DB::raw('DATE(voucher_date)'))
                ->get()
                ->keyBy('day_key')
            : collect();

        $soldCogsByDay = collect();
        $returnedCogsByDay = collect();

        if ($canViewProfit) {
            $hasUnitRatio = Schema::hasColumn('sale_details', 'unit_ratio');
            $costExpr = $hasUnitRatio
                ? 'CASE WHEN sd.cost_price > 0 THEN sd.cost_price ELSE COALESCE(p.product_cost, 0) * GREATEST(1, COALESCE(sd.unit_ratio, 1)) END'
                : 'CASE WHEN sd.cost_price > 0 THEN sd.cost_price ELSE COALESCE(p.product_cost, 0) END';

            $soldCogsByDay = DB::table('sale_details as sd')
                ->join('sales as s', 's.id', '=', 'sd.sale_id')
                ->leftJoin('products as p', 'p.id', '=', 'sd.product_id')
                ->where('s.status', 'Completed')
                ->whereBetween('s.date', [$startDate, $endDate])
                ->selectRaw("DATE(s.date) as day_key, COALESCE(SUM(sd.quantity * ({$costExpr})), 0) as cogs_cents")
                ->groupBy(DB::raw('DATE(s.date)'))
                ->get()
                ->keyBy('day_key');

            if (Schema::hasTable('sale_return_details') && Schema::hasTable('sale_returns')) {
                $hasRetUnitRatio = Schema::hasColumn('sale_return_details', 'unit_ratio');
                $hasSaleDetailFk = Schema::hasColumn('sale_return_details', 'sale_detail_id');
                $fallbackRetExpr = $hasRetUnitRatio
                    ? 'COALESCE(p.product_cost, 0) * GREATEST(1, COALESCE(srd.unit_ratio, 1))'
                    : 'COALESCE(p.product_cost, 0)';

                $retQuery = DB::table('sale_return_details as srd')
                    ->join('sale_returns as sr', 'sr.id', '=', 'srd.sale_return_id')
                    ->leftJoin('products as p', 'p.id', '=', 'srd.product_id')
                    ->where('sr.status', 'Completed')
                    ->whereBetween('sr.date', [$startDate, $endDate]);

                if ($hasSaleDetailFk) {
                    $retQuery->leftJoin('sale_details as sd', 'sd.id', '=', 'srd.sale_detail_id');
                    $retCostExpr = "CASE WHEN sd.id IS NOT NULL AND sd.cost_price > 0 THEN sd.cost_price ELSE {$fallbackRetExpr} END";
                } else {
                    $retCostExpr = $fallbackRetExpr;
                }

                $returnedCogsByDay = $retQuery
                    ->selectRaw("DATE(sr.date) as day_key, COALESCE(SUM(srd.quantity * ({$retCostExpr})), 0) as returned_cogs_cents")
                    ->groupBy(DB::raw('DATE(sr.date)'))
                    ->get()
                    ->keyBy('day_key');
            }
        }

        $labels = [];
        $dates = [];
        $netRevenueSeries = [];
        $cashInSeries = [];
        $cashOutSeries = [];
        $ordersSeries = [];
        $grossProfitSeries = [];

        for ($i = 0; $i < $normalizedDays; $i++) {
            $cursor = $startDate->copy()->addDays($i);
            $dayKey = $cursor->format('Y-m-d');
            $dates[] = $dayKey;
            $labels[] = $cursor->format('d/m');

            $saleRow = $salesByDay->get($dayKey);
            $returnRow = $returnsByDay->get($dayKey);
            $cashRow = $cashflowByDay->get($dayKey);

            $daySalesCents = (int) ($saleRow->sales_cents ?? 0);
            $dayReturnCents = (int) ($returnRow->return_cents ?? 0);
            $dayNetRevCents = $daySalesCents - $dayReturnCents;

            $netRevenueSeries[] = (int) round($dayNetRevCents / 100);
            $ordersSeries[] = (int) ($saleRow->orders_count ?? 0);
            $cashInSeries[] = (int) round(((int) ($cashRow->receipt_cents ?? 0)) / 100);
            $cashOutSeries[] = (int) round(((int) ($cashRow->payment_cents ?? 0)) / 100);

            if ($canViewProfit) {
                $daySoldCogs = (int) ($soldCogsByDay->get($dayKey)->cogs_cents ?? 0);
                $dayRetCogs = (int) ($returnedCogsByDay->get($dayKey)->returned_cogs_cents ?? 0);
                $grossProfitSeries[] = (int) round(($dayNetRevCents - ($daySoldCogs - $dayRetCogs)) / 100);
            }
        }

        $payload = [
            'days' => $normalizedDays,
            'labels' => $labels,
            'dates' => $dates,
            'net_revenue' => $netRevenueSeries,
            'cash_in' => $cashInSeries,
            'cash_out' => $cashOutSeries,
            'orders_count' => $ordersSeries,
        ];

        if ($canViewProfit) {
            $payload['gross_profit'] = $grossProfitSeries;
        }

        return $payload;
    }

    /**
     * Query Top N best-selling products in a period (ONLY_FULL_GROUP_BY compliant).
     *
     * @return array<int, array<string, mixed>>
     */
    public function queryTopProductsInPeriod(Carbon $start, Carbon $end, int $limit = 10): array
    {
        if (!Schema::hasTable('sale_details') || !Schema::hasTable('sales')) {
            return [];
        }

        $hasUnitRatio = Schema::hasColumn('sale_details', 'unit_ratio');
        $hasUnitName = Schema::hasColumn('sale_details', 'unit_name');

        $qtyExpr = $hasUnitRatio
            ? 'sd.quantity * GREATEST(1, COALESCE(sd.unit_ratio, 1))'
            : 'sd.quantity';
        $unitExpr = $hasUnitName
            ? "COALESCE(MAX(p.product_unit), MAX(sd.unit_name), 'Cái')"
            : "COALESCE(MAX(p.product_unit), 'Cái')";

        $rows = DB::table('sale_details as sd')
            ->join('sales as s', 's.id', '=', 'sd.sale_id')
            ->leftJoin('products as p', 'p.id', '=', 'sd.product_id')
            ->where('s.status', 'Completed')
            ->whereBetween('s.date', [$start, $end])
            ->selectRaw("
                COALESCE(sd.product_id, 0) as product_group_id,
                COALESCE(MAX(p.product_name), MAX(sd.product_name)) as product_name,
                COALESCE(MAX(p.product_code), MAX(sd.product_code)) as product_code,
                {$unitExpr} as product_unit,
                COALESCE(SUM({$qtyExpr}), 0) as total_qty,
                COALESCE(SUM(sd.sub_total), 0) as revenue_cents
            ")
            ->groupBy(DB::raw('COALESCE(sd.product_id, 0)'))
            ->orderByDesc('total_qty')
            ->orderByDesc('revenue_cents')
            ->limit($limit)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'product_id' => ((int) $row->product_group_id) > 0 ? (int) $row->product_group_id : null,
                'product_name' => (string) ($row->product_name ?: 'Sản phẩm'),
                'product_code' => (string) ($row->product_code ?? ''),
                'product_unit' => (string) ($row->product_unit ?: 'Cái'),
                'quantity' => (int) $row->total_qty,
                'revenue' => (int) round(((int) $row->revenue_cents) / 100),
            ];
        }

        return $result;
    }

    /**
     * Query Top N highest-spending named customers in a period (excludes walk-in id=1, ONLY_FULL_GROUP_BY compliant).
     *
     * @return array<int, array<string, mixed>>
     */
    public function queryTopCustomersInPeriod(Carbon $start, Carbon $end, int $limit = 10): array
    {
        if (!Schema::hasTable('sales') || !Schema::hasTable('customers')) {
            return [];
        }

        $query = DB::table('sales as s')
            ->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.status', 'Completed')
            ->whereBetween('s.date', [$start, $end])
            ->whereNotNull('s.customer_id')
            ->where('s.customer_id', '!=', 1);

        if (Schema::hasTable('sale_returns')) {
            $returnsSub = DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereBetween('date', [$start, $end])
                ->whereNotNull('customer_id')
                ->where('customer_id', '!=', 1)
                ->selectRaw('customer_id, COALESCE(SUM(total_amount), 0) as return_cents')
                ->groupBy('customer_id');

            $query->leftJoinSub($returnsSub, 'sr_agg', function ($join) {
                $join->on('sr_agg.customer_id', '=', 's.customer_id');
            });

            $netExpr = 'GREATEST(0, COALESCE(SUM(s.total_amount), 0) - COALESCE(MAX(sr_agg.return_cents), 0))';
        } else {
            $netExpr = 'COALESCE(SUM(s.total_amount), 0)';
        }

        $rows = $query
            ->selectRaw("
                c.id as customer_id,
                c.customer_name,
                c.customer_phone,
                COUNT(s.id) as orders_count,
                {$netExpr} as net_spent_cents
            ")
            ->groupBy('c.id', 'c.customer_name', 'c.customer_phone')
            ->having('net_spent_cents', '>', 0)
            ->orderByDesc('net_spent_cents')
            ->orderByDesc('orders_count')
            ->limit($limit)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'customer_id' => (int) $row->customer_id,
                'customer_name' => (string) $row->customer_name,
                'customer_phone' => (string) ($row->customer_phone ?? ''),
                'orders_count' => (int) $row->orders_count,
                'total_spent' => (int) round(((int) $row->net_spent_cents) / 100),
            ];
        }

        return $result;
    }

    /**
     * Query the 5 "Cần chú ý" actionable operational warnings.
     *
     * @return array<string, array<string, mixed>>
     */
    public function queryAttentionAlerts(Carbon $now): array
    {
        // 1. Low stock & out of stock products
        $lowStockCount = Schema::hasTable('products')
            ? Product::without(['media'])
                ->where('product_quantity', '>', 0)
                ->whereColumn('product_quantity', '<=', 'product_stock_alert')
                ->count()
            : 0;

        $outOfStockCount = Schema::hasTable('products')
            ? Product::without(['media'])
                ->where('product_quantity', '<=', 0)
                ->count()
            : 0;

        // 2. Overdue customer debts / due debt reminders
        $overdueDebtsCount = 0;
        $overdueOnlyCount = 0;
        $dueReminderCount = 0;
        $flaggedDebtTotalCents = 0;

        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'debt_amount')) {
            $setting = Schema::hasTable('settings') ? Setting::without(['currency'])->first() : null;
            $settingAttrs = $setting ? $setting->getAttributes() : [];
            $defaultLimitDays = isset($settingAttrs['default_credit_limit_days']) && $settingAttrs['default_credit_limit_days'] !== null
                ? (int) $settingAttrs['default_credit_limit_days']
                : 30;
            $defaultLimitAmountCents = isset($settingAttrs['default_credit_limit_amount']) && $settingAttrs['default_credit_limit_amount'] !== null
                ? (int) $settingAttrs['default_credit_limit_amount']
                : null;

            $hasChannelCol = Schema::hasTable('sales') && Schema::hasColumn('sales', 'channel');
            $oldestUnpaidByCustomer = Schema::hasTable('sales')
                ? DB::table('sales')
                    ->where('status', '!=', 'Cancelled')
                    ->when($hasChannelCol, static function ($q): void {
                        $q->where(static function ($sub): void {
                            $sub->whereNull('channel')
                                ->orWhere('channel', '!=', 'online')
                                ->orWhere('status', '!=', 'Pending');
                        });
                    })
                    ->where('due_amount', '>', 0)
                    ->whereNotNull('customer_id')
                    ->where('customer_id', '!=', 1)
                    ->selectRaw('customer_id, MIN(date) as oldest_date, COALESCE(SUM(due_amount), 0) as sales_due_cents')
                    ->groupBy('customer_id')
                    ->get()
                    ->keyBy('customer_id')
                : collect();

            $candidateCustomerIds = $oldestUnpaidByCustomer->keys()->all();

            $debtCustomers = DB::table('customers')
                ->where('id', '!=', 1)
                ->where(function ($q) use ($candidateCustomerIds) {
                    $q->where('debt_amount', '>', 0);
                    if (!empty($candidateCustomerIds)) {
                        $q->orWhereIn('id', $candidateCustomerIds);
                    }
                })
                ->get([
                    'id',
                    'debt_amount',
                    'credit_limit_amount',
                    'credit_limit_days',
                    'next_reminder_at',
                ]);

            $todayDay = $now->copy()->startOfDay();

            foreach ($debtCustomers as $cust) {
                $saleAgg = $oldestUnpaidByCustomer->get($cust->id);
                $effectiveDebtCents = max((int) $cust->debt_amount, (int) ($saleAgg->sales_due_cents ?? 0));
                if ($effectiveDebtCents <= 0) {
                    continue;
                }

                $isReminderDue = !empty($cust->next_reminder_at) && Carbon::parse($cust->next_reminder_at)->lte($now);

                $limitDays = $cust->credit_limit_days !== null
                    ? (int) $cust->credit_limit_days
                    : $defaultLimitDays;

                $limitAmountCents = $cust->credit_limit_amount !== null
                    ? (int) $cust->credit_limit_amount
                    : $defaultLimitAmountCents;

                $oldestDays = 0;
                $hasUnpaidInvoice = $saleAgg !== null && !empty($saleAgg->oldest_date);
                if ($hasUnpaidInvoice) {
                    $oldestDay = Carbon::parse($saleAgg->oldest_date)->startOfDay();
                    $oldestDays = $oldestDay->greaterThan($todayDay) ? 0 : (int) $oldestDay->diffInDays($todayDay);
                }

                $isOverdue = ($hasUnpaidInvoice && $oldestDays > $limitDays)
                    || ($limitAmountCents !== null && $effectiveDebtCents > $limitAmountCents);

                if ($isReminderDue) {
                    $dueReminderCount++;
                }
                if ($isOverdue) {
                    $overdueOnlyCount++;
                }
                if ($isReminderDue || $isOverdue) {
                    $overdueDebtsCount++;
                    $flaggedDebtTotalCents += $effectiveDebtCents;
                }
            }
        }

        // 3. Unclosed / long-open cash shifts
        $openShiftsCount = 0;
        $longOpenShiftsCount = 0;
        if (Schema::hasTable('cash_shifts')) {
            $openShiftsCount = (int) DB::table('cash_shifts')
                ->where('status', 'open')
                ->count();

            $longOpenShiftsCount = (int) DB::table('cash_shifts')
                ->where('status', 'open')
                ->where('opened_at', '<=', $now->copy()->subHours(12))
                ->count();
        }

        // 4. Orders with outstanding due_amount > 0
        $unpaidOrdersCount = 0;
        $unpaidOrdersAmountVnd = 0;
        if (Schema::hasTable('sales')) {
            $hasSalesChannel = Schema::hasColumn('sales', 'channel');
            $unpaidRow = DB::table('sales')
                ->where('status', '!=', 'Cancelled')
                ->when($hasSalesChannel, static function ($q): void {
                    $q->where(static function ($sub): void {
                        $sub->whereNull('channel')
                            ->orWhere('channel', '!=', 'online')
                            ->orWhere('status', '!=', 'Pending');
                    });
                })
                ->where('due_amount', '>', 0)
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(due_amount), 0) as due_cents')
                ->first();

            $unpaidOrdersCount = (int) ($unpaidRow->cnt ?? 0);
            $unpaidOrdersAmountVnd = (int) round(((int) ($unpaidRow->due_cents ?? 0)) / 100);
        }

        // 5. Promotions & Vouchers expiring within the next 7 days
        $windowEnd = $now->copy()->addDays(7)->endOfDay();
        $expiringPromotionsCount = Schema::hasTable('promotions')
            ? (int) DB::table('promotions')
                ->where('is_active', true)
                ->whereNotNull('ends_at')
                ->whereBetween('ends_at', [$now, $windowEnd])
                ->count()
            : 0;

        $expiringVouchersCount = Schema::hasTable('vouchers')
            ? (int) DB::table('vouchers')
                ->where('is_active', true)
                ->whereNotNull('ends_at')
                ->whereBetween('ends_at', [$now, $windowEnd])
                ->count()
            : 0;

        return [
            'stock' => [
                'count' => $lowStockCount + $outOfStockCount,
                'low_stock_count' => $lowStockCount,
                'out_of_stock_count' => $outOfStockCount,
                'low_url' => route('products.index', ['stock_filter' => 'low']),
                'out_url' => route('products.index', ['stock_filter' => 'out']),
            ],
            'overdue_debts' => [
                'count' => $overdueDebtsCount,
                'overdue_count' => $overdueOnlyCount,
                'due_reminder_count' => $dueReminderCount,
                'total_amount' => (int) round($flaggedDebtTotalCents / 100),
                'url' => route('debts.index'),
            ],
            'open_shifts' => [
                'count' => $openShiftsCount,
                'long_open_count' => $longOpenShiftsCount,
                'url' => route('cash-shifts.index'),
            ],
            'unpaid_orders' => [
                'count' => $unpaidOrdersCount,
                'total_due_amount' => $unpaidOrdersAmountVnd,
                'url' => route('sales.index', ['due_only' => 1]),
            ],
            'expiring_offers' => [
                'count' => $expiringPromotionsCount + $expiringVouchersCount,
                'promotions_count' => $expiringPromotionsCount,
                'vouchers_count' => $expiringVouchersCount,
                'promotions_url' => route('promotions.index'),
                'vouchers_url' => route('vouchers.index'),
            ],
        ];
    }

    /**
     * Sum raw BIGINT×100 COGS for Completed sales in [start, end] from sale_details.cost_price * quantity.
     */
    public function sumSoldCogsCents(Carbon $start, Carbon $end): int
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

    /**
     * Sum raw BIGINT×100 COGS for Completed sale_returns in [start, end], linked back to sale_details.cost_price.
     */
    public function sumReturnedCogsCents(Carbon $start, Carbon $end): int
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
