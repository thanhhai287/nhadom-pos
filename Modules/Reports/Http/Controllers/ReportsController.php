<?php

namespace Modules\Reports\Http\Controllers;

use App\Models\User;
use Barryvdh\Snappy\Facades\SnappyPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Product\Entities\Category;
use Modules\Reports\Exports\EndOfDayReportExport;
use Modules\Reports\Exports\HkdLedgerExport;
use Modules\Reports\Exports\InventoryMovementReportExport;
use Modules\Reports\Exports\ProfitLossReportExport;
use Modules\Reports\Exports\SalesReportExport;
use Modules\Reports\Exports\TaxDeclarationSummaryExport;
use Modules\Reports\Exports\TaxRevenueReportExport;
use Modules\Reports\Services\HkdLedgerService;
use Modules\Reports\Services\ReportService;
use Modules\Reports\Services\TaxRevenueReportService;
use Modules\Sale\Entities\CashShift;

class ReportsController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly TaxRevenueReportService $taxRevenueReportService,
        private readonly HkdLedgerService $hkdLedgerService
    ) {
    }

    public function endOfDay(Request $request)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $report = $this->reportService->endOfDayReport($request->only([
            'date',
            'start_date',
            'end_date',
            'user_id',
            'cash_shift_id',
        ]));

        $users = User::query()->orderBy('name')->get(['id', 'name']);
        $shifts = Schema::hasTable('cash_shifts')
            ? CashShift::with('user:id,name')
                ->orderByDesc('opened_at')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
            : collect();

        $paperSize = strtolower((string) $request->query('paper', 'a4')) === 'k80' ? 'k80' : 'a4';

        return view('reports::end-of-day.index', [
            'report' => $report,
            'users' => $users,
            'shifts' => $shifts,
            'paperSize' => $paperSize,
        ]);
    }

    public function exportEndOfDay(Request $request)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $report = $this->reportService->endOfDayReport($request->only([
            'date',
            'start_date',
            'end_date',
            'user_id',
            'cash_shift_id',
        ]));

        $filename = sprintf(
            'bao-cao-cuoi-ngay_%s_%s.xlsx',
            $report['filters']['start_date'],
            $report['filters']['end_date']
        );

        return Excel::download(new EndOfDayReportExport($report), $filename);
    }

    public function sales(Request $request)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $report = $this->reportService->salesReport($request->only([
            'start_date',
            'end_date',
            'group_by',
            'interval',
        ]));

        return view('reports::sales.index', [
            'report' => $report,
            'groupByOptions' => ReportService::SALES_GROUP_BY_OPTIONS,
        ]);
    }

    public function exportSales(Request $request)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $report = $this->reportService->salesReport($request->only([
            'start_date',
            'end_date',
            'group_by',
            'interval',
        ]));

        $filename = sprintf(
            'bao-cao-ban-hang_%s_%s_%s.xlsx',
            $report['filters']['group_by'],
            $report['filters']['start_date'],
            $report['filters']['end_date']
        );

        return Excel::download(new SalesReportExport($report), $filename);
    }

    public function profitLoss(Request $request)
    {
        abort_if(Gate::denies('access_profit_loss_report') || Gate::denies('view_cost_and_profit'), 403);

        $report = $this->reportService->profitLossReport($request->only([
            'start_date',
            'end_date',
        ]));

        return view('reports::profit-loss.index', [
            'report' => $report,
        ]);
    }

    public function exportProfitLoss(Request $request)
    {
        abort_if(Gate::denies('access_profit_loss_report') || Gate::denies('view_cost_and_profit'), 403);

        $report = $this->reportService->profitLossReport($request->only([
            'start_date',
            'end_date',
        ]));

        $filename = sprintf(
            'bao-cao-lai-lo_%s_%s.xlsx',
            $report['filters']['start_date'],
            $report['filters']['end_date']
        );

        return Excel::download(new ProfitLossReportExport($report), $filename);
    }

    public function inventoryMovement(Request $request)
    {
        abort_if(!Gate::any(['access_reports', 'access_inventory_report']), 403);

        $canViewCost = Gate::allows('view_cost_and_profit');
        $report = $this->reportService->inventoryMovementReport(
            $request->only(['start_date', 'end_date', 'category_id', 'q']),
            $canViewCost
        );

        $categories = Schema::hasTable('categories')
            ? Category::query()->orderBy('category_name')->get(['id', 'category_name'])
            : collect();

        return view('reports::inventory-movement.index', [
            'report' => $report,
            'categories' => $categories,
            'canViewCost' => $canViewCost,
        ]);
    }

    public function exportInventoryMovement(Request $request)
    {
        abort_if(!Gate::any(['access_reports', 'access_inventory_report']), 403);

        $canViewCost = Gate::allows('view_cost_and_profit');
        $report = $this->reportService->inventoryMovementReport(
            $request->only(['start_date', 'end_date', 'category_id', 'q']),
            $canViewCost
        );

        $filename = sprintf(
            'bao-cao-xuat-nhap-ton_%s_%s.xlsx',
            $report['filters']['start_date'],
            $report['filters']['end_date']
        );

        return Excel::download(new InventoryMovementReportExport($report), $filename);
    }

    public function taxRevenue(Request $request)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $report = $this->taxRevenueReportService->generate($request->only([
            'year',
            'period_type',
            'period',
        ]));

        return view('reports::tax-revenue.index', [
            'report' => $report,
        ]);
    }

    public function exportTaxRevenue(Request $request)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $report = $this->taxRevenueReportService->generate($request->only([
            'year',
            'period_type',
            'period',
        ]));

        $f = $report['filters'];
        $periodSuffix = $f['period'] !== null
            ? sprintf('%s-%02d', $f['period_type'], (int) $f['period'])
            : $f['period_type'];

        $filename = sprintf('bao-cao-doanh-thu-nhom-nganh-thue_%d_%s.xlsx', $f['year'], $periodSuffix);

        return Excel::download(new TaxRevenueReportExport($report), $filename);
    }

    public function hkdLedger(Request $request)
    {
        abort_if(Gate::denies('access_reports') || Gate::denies('view_cost_and_profit'), 403);

        $payload = $this->hkdLedgerService->buildLedgerPayload($request->only([
            'template',
            'start_date',
            'end_date',
        ]));

        $declarationSummary = $this->hkdLedgerService->buildTaxDeclarationSummary(
            $payload['filters']['start'],
            $payload['filters']['end']
        );

        return view('reports::hkd-ledger.index', [
            'ledger' => $payload,
            'templates' => $this->hkdLedgerService->availableTemplates(),
            'declarationSummary' => $declarationSummary,
        ]);
    }

    public function exportHkdLedger(Request $request)
    {
        abort_if(Gate::denies('access_reports') || Gate::denies('view_cost_and_profit'), 403);

        $payload = $this->hkdLedgerService->buildLedgerPayload($request->only([
            'template',
            'start_date',
            'end_date',
        ]));

        $filename = sprintf(
            'so-hkd_%s_%s_%s.xlsx',
            $payload['template_key'],
            $payload['filters']['start_date'],
            $payload['filters']['end_date']
        );

        return Excel::download(
            new HkdLedgerExport($payload['template'], $payload['rows'], $payload['totals']),
            $filename
        );
    }

    public function printHkdLedger(Request $request)
    {
        abort_if(Gate::denies('access_reports') || Gate::denies('view_cost_and_profit'), 403);

        $payload = $this->hkdLedgerService->buildLedgerPayload($request->only([
            'template',
            'start_date',
            'end_date',
        ]));

        return view('reports::hkd-ledger.print', [
            'ledger' => $payload,
            'isPdf' => false,
            'autoPrint' => $request->boolean('autoprint'),
        ]);
    }

    public function pdfHkdLedger(Request $request)
    {
        abort_if(Gate::denies('access_reports') || Gate::denies('view_cost_and_profit'), 403);

        $payload = $this->hkdLedgerService->buildLedgerPayload($request->only([
            'template',
            'start_date',
            'end_date',
        ]));

        $filename = sprintf(
            'so-hkd_%s_%s_%s.pdf',
            $payload['template_key'],
            $payload['filters']['start_date'],
            $payload['filters']['end_date']
        );

        putenv('XDG_CACHE_HOME=/tmp');

        $pdf = SnappyPdf::loadView('reports::hkd-ledger.print', [
            'ledger' => $payload,
            'isPdf' => true,
            'autoPrint' => false,
        ])->setPaper('a4')
            ->setOrientation('landscape')
            ->setOption('encoding', 'UTF-8')
            ->setOption('margin-top', 10)
            ->setOption('margin-bottom', 10)
            ->setOption('margin-left', 10)
            ->setOption('margin-right', 10);

        return $pdf->download($filename);
    }

    public function exportTaxDeclarationSummary(Request $request)
    {
        abort_if(Gate::denies('access_reports') || Gate::denies('view_cost_and_profit'), 403);

        $range = $this->reportService->resolveDateRange(
            $request->query('start_date') ? (string) $request->query('start_date') : null,
            $request->query('end_date') ? (string) $request->query('end_date') : null
        );

        $format = strtolower(trim((string) $request->query('format', 'xlsx')));

        if ($format === 'xml') {
            return response()->json([
                'message' => HkdLedgerService::XML_ETAX_UNSUPPORTED_REASON,
                'xml_etax_supported' => false,
            ], 422);
        }

        $summary = $this->hkdLedgerService->buildTaxDeclarationSummary($range['start'], $range['end']);

        if ($format === 'json') {
            $jsonFilename = sprintf('tong-hop-ke-khai-thue_%s_%s.json', $range['start_date'], $range['end_date']);

            return response()->json($summary, 200, [
                'Content-Disposition' => 'attachment; filename="' . $jsonFilename . '"',
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }

        $xlsxFilename = sprintf('tong-hop-ke-khai-thue_%s_%s.xlsx', $range['start_date'], $range['end_date']);

        return Excel::download(new TaxDeclarationSummaryExport($summary), $xlsxFilename);
    }

    public function profitLossReport(Request $request)
    {
        abort_if(Gate::denies('access_profit_loss_report') || Gate::denies('view_cost_and_profit'), 403);

        return redirect()->route('reports.profit-loss', $request->query());
    }

    public function paymentsReport(Request $request)
    {
        abort_if(Gate::denies('access_reports'), 403);

        return redirect()->route('reports.end-of-day', $request->query());
    }

    public function salesReport(Request $request)
    {
        abort_if(Gate::denies('access_reports'), 403);

        return redirect()->route('reports.sales', $request->query());
    }

    public function purchasesReport()
    {
        abort_if(Gate::denies('access_reports'), 403);

        return view('reports::purchases.index');
    }

    public function salesReturnReport()
    {
        abort_if(Gate::denies('access_reports'), 403);

        return view('reports::sales-return.index');
    }

    public function purchasesReturnReport()
    {
        abort_if(Gate::denies('access_reports'), 403);

        return view('reports::purchases-return.index');
    }
}
