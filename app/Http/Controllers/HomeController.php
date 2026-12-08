<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class HomeController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService
    ) {
    }

    public function index()
    {
        $canViewProfit = Gate::allows('view_cost_and_profit');
        $canViewTotalStats = Gate::allows('show_total_stats');

        $summary = $this->dashboardService->getSummary($canViewProfit, $canViewTotalStats);
        $summary = $this->restrictSummaryByPermissions($summary, $canViewTotalStats);

        $canViewRevenueChart = Gate::allows('show_weekly_sales_purchases');
        $initialChart = $canViewRevenueChart
            ? $this->restrictChartByPermissions($this->dashboardService->getChartData(7, $canViewProfit))
            : null;

        return view('home', array_merge($summary, [
            'initial_chart' => $initialChart,
            'can_view_revenue_chart' => $canViewRevenueChart,
        ]));
    }

    public function chartData(Request $request): JsonResponse
    {
        abort_if(Gate::denies('show_weekly_sales_purchases'), 403);

        $days = (int) $request->query('days', 7);
        $normalizedDays = $days === 30 ? 30 : 7;
        $canViewProfit = Gate::allows('view_cost_and_profit');

        return response()->json($this->restrictChartByPermissions(
            $this->dashboardService->getChartData($normalizedDays, $canViewProfit)
        ));
    }

    /**
     * Ẩn các khối tiền trên bảng điều khiển với người dùng không có quyền xem tương ứng:
     * - show_total_stats: doanh thu thuần, tiền mặt thực thu hôm nay;
     * - show_month_overview: top sản phẩm / khách hàng trong tháng (kèm doanh thu, chi tiêu);
     * - show_notifications: khối "Cần chú ý" (công nợ quá hạn, đơn chưa thu đủ...).
     *
     * @param array<string, mixed> $summary
     * @return array<string, mixed>
     */
    private function restrictSummaryByPermissions(array $summary, bool $canViewTotalStats): array
    {
        if (!$canViewTotalStats) {
            unset($summary['today_cards']['net_revenue'], $summary['today_cards']['cash_collected']);
        }

        $canViewMonthOverview = Gate::allows('show_month_overview');
        if (!$canViewMonthOverview) {
            $summary['top_products'] = [];
            $summary['top_customers'] = [];
        }

        $canViewNotifications = Gate::allows('show_notifications');

        $summary['can_view_month_overview'] = $canViewMonthOverview;
        $summary['can_view_notifications'] = $canViewNotifications;

        return $summary;
    }

    /**
     * Biểu đồ doanh thu cần quyền show_weekly_sales_purchases; chuỗi dòng tiền thu/chi cần thêm show_monthly_cashflow.
     *
     * @param array<string, mixed> $chart
     * @return array<string, mixed>
     */
    private function restrictChartByPermissions(array $chart): array
    {
        abort_if(Gate::denies('show_weekly_sales_purchases'), 403);

        if (Gate::denies('show_monthly_cashflow')) {
            unset($chart['cash_in'], $chart['cash_out']);
        }

        return $chart;
    }
}
