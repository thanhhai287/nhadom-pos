<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Expense\Entities\Expense;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturnPayment;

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
        $initialChart = $this->dashboardService->getChartData(7, $canViewProfit);

        return view('home', array_merge($summary, [
            'initial_chart' => $initialChart,
        ]));
    }

    public function chartData(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 7);
        $normalizedDays = $days === 30 ? 30 : 7;
        $canViewProfit = Gate::allows('view_cost_and_profit');

        return response()->json(
            $this->dashboardService->getChartData($normalizedDays, $canViewProfit)
        );
    }

    public function currentMonthChart(Request $request): JsonResponse
    {
        $now = now();
        $todayStart = $now->copy()->startOfDay();
        $todayNoon = $now->copy()->setTime(12, 0, 0);
        $todayEvening = $now->copy()->setTime(17, 0, 0);
        $todayEnd = $now->copy()->endOfDay();

        $todayRow = DB::table('sales')
            ->where('status', 'Completed')
            ->whereBetween('date', [$todayStart, $todayEnd])
            ->selectRaw('
                COALESCE(SUM(CASE WHEN HOUR(created_at) < 12 THEN total_amount ELSE 0 END), 0) as morning_cents,
                COALESCE(SUM(CASE WHEN HOUR(created_at) >= 12 AND HOUR(created_at) < 17 THEN total_amount ELSE 0 END), 0) as afternoon_cents,
                COALESCE(SUM(CASE WHEN HOUR(created_at) >= 17 THEN total_amount ELSE 0 END), 0) as night_cents
            ')
            ->first();

        $month = $request->filled('month') ? (int) $request->input('month') : (int) $now->format('m');
        $year = $request->filled('year') ? (int) $request->input('year') : (int) $now->format('Y');

        $monthStart = Carbon::createFromDate($year, max(1, min(12, $month)), 1)->startOfMonth()->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->endOfDay();

        $monthRow = DB::table('sales')
            ->where('status', 'Completed')
            ->whereBetween('date', [$monthStart, $monthEnd])
            ->selectRaw('
                COALESCE(SUM(CASE WHEN HOUR(created_at) < 12 THEN total_amount ELSE 0 END), 0) as morning_cents,
                COALESCE(SUM(CASE WHEN HOUR(created_at) >= 12 AND HOUR(created_at) < 17 THEN total_amount ELSE 0 END), 0) as afternoon_cents,
                COALESCE(SUM(CASE WHEN HOUR(created_at) >= 17 THEN total_amount ELSE 0 END), 0) as night_cents
            ')
            ->first();

        return response()->json([
            'morning' => (int) round(((int) ($todayRow->morning_cents ?? 0)) / 100),
            'afternoon' => (int) round(((int) ($todayRow->afternoon_cents ?? 0)) / 100),
            'night' => (int) round(((int) ($todayRow->night_cents ?? 0)) / 100),
            'morningMonth' => (int) round(((int) ($monthRow->morning_cents ?? 0)) / 100),
            'afternoonMonth' => (int) round(((int) ($monthRow->afternoon_cents ?? 0)) / 100),
            'nightMonth' => (int) round(((int) ($monthRow->night_cents ?? 0)) / 100),
        ]);
    }

    public function salesPurchasesChart(Request $request): JsonResponse
    {
        $sales = $this->salesChartData($request);

        return response()->json(['sales' => $sales]);
    }

    public function paymentChart(): JsonResponse
    {
        $dates = collect();
        foreach (range(-11, 0) as $i) {
            $date = now()->addMonths($i)->format('m-Y');
            $dates->put($date, 0);
        }

        $dateRange = Carbon::today()->subYear()->startOfDay();

        $aggregateByMonth = static function (string $modelClass) use ($dateRange) {
            return $modelClass::query()
                ->where('date', '>=', $dateRange)
                ->selectRaw("DATE_FORMAT(date, '%m-%Y') as month_label, COALESCE(SUM(amount), 0) as amount")
                ->groupBy(DB::raw("DATE_FORMAT(date, '%m-%Y')"))
                ->orderBy(DB::raw('MIN(date)'))
                ->get()
                ->mapWithKeys(fn ($row) => [$row->month_label => ((int) $row->getRawOriginal('amount')) / 100])
                ->all();
        };

        $salePayments = $aggregateByMonth(SalePayment::class);
        $saleReturnPayments = $aggregateByMonth(SaleReturnPayment::class);
        $purchasePayments = $aggregateByMonth(PurchasePayment::class);
        $purchaseReturnPayments = $aggregateByMonth(PurchaseReturnPayment::class);
        $expenses = $aggregateByMonth(Expense::class);

        $paymentReceived = array_merge_numeric_values($salePayments, $purchaseReturnPayments);
        $paymentSent = array_merge_numeric_values($purchasePayments, $saleReturnPayments, $expenses);

        $datesReceived = $dates->merge($paymentReceived);
        $datesSent = $dates->merge($paymentSent);

        $receivedPayments = [];
        $sentPayments = [];
        $months = [];

        foreach ($datesReceived as $key => $value) {
            $receivedPayments[] = $value;
            $months[] = $key;
        }

        foreach ($datesSent as $value) {
            $sentPayments[] = $value;
        }

        return response()->json([
            'payment_sent' => $sentPayments,
            'payment_received' => $receivedPayments,
            'months' => $months,
        ]);
    }

    public function salesChartData(Request $request): JsonResponse
    {
        $pickerValue = (string) $request->input('picker_value', '');
        $now = now();

        if ($pickerValue === 'Monthly') {
            $year = (int) $now->format('Y');
            $statistics = DB::table('sale_details as sd')
                ->join('sales as s', 's.id', '=', 'sd.sale_id')
                ->where('s.status', 'Completed')
                ->whereYear('s.date', $year)
                ->selectRaw('MONTH(s.date) as statistic_day, COALESCE(SUM(sd.quantity), 0) as count')
                ->groupBy(DB::raw('MONTH(s.date)'))
                ->orderBy(DB::raw('MONTH(s.date)'))
                ->get();

            $data = DB::table('sales')
                ->where('status', 'Completed')
                ->whereYear('date', $year)
                ->selectRaw('MONTH(date) as date, COALESCE(SUM(total_amount), 0) as count, payment_method')
                ->groupBy(DB::raw('MONTH(date)'), 'payment_method')
                ->orderBy(DB::raw('MONTH(date)'))
                ->get();
        } elseif ($pickerValue === 'Yearly') {
            $statistics = DB::table('sale_details as sd')
                ->join('sales as s', 's.id', '=', 'sd.sale_id')
                ->where('s.status', 'Completed')
                ->selectRaw('YEAR(s.date) as statistic_day, COALESCE(SUM(sd.quantity), 0) as count')
                ->groupBy(DB::raw('YEAR(s.date)'))
                ->orderBy(DB::raw('YEAR(s.date)'))
                ->get();

            $data = DB::table('sales')
                ->where('status', 'Completed')
                ->selectRaw('YEAR(date) as date, COALESCE(SUM(total_amount), 0) as count, payment_method')
                ->groupBy(DB::raw('YEAR(date)'), 'payment_method')
                ->orderBy(DB::raw('YEAR(date)'))
                ->get();
        } else {
            $year = $request->filled('year') ? (int) $request->input('year') : (int) $now->format('Y');
            $month = $request->filled('month') ? (int) $request->input('month') : (int) $now->format('m');

            $statistics = DB::table('sale_details as sd')
                ->join('sales as s', 's.id', '=', 'sd.sale_id')
                ->where('s.status', 'Completed')
                ->whereYear('s.date', $year)
                ->whereMonth('s.date', $month)
                ->selectRaw('DATE(s.date) as statistic_day, COALESCE(SUM(sd.quantity), 0) as count')
                ->groupBy(DB::raw('DATE(s.date)'))
                ->orderBy(DB::raw('DATE(s.date)'))
                ->get();

            $data = DB::table('sales')
                ->where('status', 'Completed')
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->selectRaw('DATE(date) as date, COALESCE(SUM(total_amount), 0) as count, payment_method')
                ->groupBy(DB::raw('DATE(date)'), 'payment_method')
                ->orderBy(DB::raw('DATE(date)'))
                ->get();
        }

        return response()->json([
            'data' => $data->values()->all(),
            'statistics_data' => $statistics->values()->all(),
        ]);
    }

    public function purchasesChartData(): JsonResponse
    {
        $dates = collect();
        foreach (range(-6, 0) as $i) {
            $date = now()->addDays($i)->format('d-m-y');
            $dates->put($date, 0);
        }

        $dateRange = Carbon::today()->subDays(6)->startOfDay();

        $purchases = Purchase::query()
            ->where('status', 'Completed')
            ->where('date', '>=', $dateRange)
            ->selectRaw("DATE_FORMAT(date, '%d-%m-%y') as day_label, COALESCE(SUM(total_amount), 0) as total_cents")
            ->groupBy(DB::raw("DATE_FORMAT(date, '%d-%m-%y')"))
            ->orderBy(DB::raw('MIN(date)'))
            ->pluck('total_cents', 'day_label');

        $dates = $dates->merge($purchases);

        $data = [];
        $days = [];
        foreach ($dates as $key => $value) {
            $data[] = ((int) $value) / 100;
            $days[] = $key;
        }

        return response()->json(['data' => $data, 'days' => $days]);
    }

    public function productStatistics(): JsonResponse
    {
        $rows = DB::table('products as p')
            ->leftJoin('sale_details as sd', 'sd.product_id', '=', 'p.id')
            ->selectRaw('p.id, p.product_name, COALESCE(SUM(sd.quantity), 0) as total_sold')
            ->groupBy('p.id', 'p.product_name')
            ->orderByDesc('total_sold')
            ->get();

        return response()->json(['statistics_day' => $rows]);
    }
}
