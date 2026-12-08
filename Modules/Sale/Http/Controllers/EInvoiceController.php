<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Http\Requests\BatchIssueEInvoiceRequest;
use Modules\Sale\Http\Requests\CancelEInvoiceRequest;
use Modules\Sale\Http\Requests\IssueEInvoiceRequest;
use Modules\Sale\Services\EInvoiceService;

class EInvoiceController extends Controller
{
    public function __construct(
        private readonly EInvoiceService $eInvoiceService
    ) {
    }

    public function index(Request $request)
    {
        abort_if(Gate::denies('access_einvoices'), 403);

        $date = $request->filled('date')
            ? Carbon::parse((string) $request->query('date'))->format('Y-m-d')
            : now()->format('Y-m-d');

        $statusFilter = trim((string) $request->query('status', ''));

        $invoicesQuery = EInvoice::query()
            ->with(['sale'])
            ->orderByDesc('id');

        if ($statusFilter !== '' && array_key_exists($statusFilter, EInvoice::STATUS_LABELS)) {
            $invoicesQuery->where('status', $statusFilter);
        }

        $invoices = $invoicesQuery->paginate(25)->withQueryString();

        $dayStart = Carbon::parse($date)->startOfDay();
        $dayEnd = Carbon::parse($date)->endOfDay();

        $unissuedSales = Sale::query()
            ->where('status', 'Completed')
            ->whereBetween('date', [$dayStart, $dayEnd])
            ->whereDoesntHave('eInvoices', function ($q) {
                $q->where('status', EInvoice::STATUS_ISSUED);
            })
            ->with(['latestEInvoice'])
            ->orderByDesc('id')
            ->get();

        $isProviderConfigured = trim((string) config('services.einvoice.base_url', '')) !== ''
            && trim((string) config('services.einvoice.api_key', '')) !== '';

        return view('sale::einvoices.index', [
            'invoices' => $invoices,
            'unissuedSales' => $unissuedSales,
            'selectedDate' => $date,
            'statusFilter' => $statusFilter,
            'isProviderConfigured' => $isProviderConfigured,
            'issueMode' => (string) (settings()->einvoice_issue_mode ?: 'manual'),
        ]);
    }

    public function issue(IssueEInvoiceRequest $request, Sale $sale)
    {
        abort_if(Gate::denies('manage_einvoices'), 403);

        $outcome = $this->eInvoiceService->issueForSale($sale);
        $invoice = $outcome['invoice'];

        if ($outcome['in_progress'] ?? false) {
            $inProgressMessage = 'Hóa đơn điện tử của đơn ' . $sale->reference . ' đang được phát hành, vui lòng thử lại sau ít phút.';

            if ($request->expectsJson()) {
                return response()->json([
                    'einvoice_id' => $invoice->id,
                    'sale_id' => $sale->id,
                    'status' => $invoice->status,
                    'message' => $inProgressMessage,
                    'skipped_idempotent' => true,
                ], 409);
            }

            toast($inProgressMessage, 'warning');

            return redirect()->back();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'einvoice_id' => $invoice->id,
                'sale_id' => $sale->id,
                'status' => $invoice->status,
                'number' => $invoice->number,
                'lookup_code' => $invoice->lookup_code,
                'lookup_url' => $invoice->lookup_url,
                'error_message' => $invoice->error_message,
                'skipped_idempotent' => $outcome['skipped_idempotent'],
            ], $invoice->status === EInvoice::STATUS_ISSUED ? 200 : 422);
        }

        if ($invoice->status === EInvoice::STATUS_ISSUED) {
            toast('Đã phát hành hóa đơn điện tử cho đơn ' . $sale->reference . '!', 'success');
        } else {
            toast('Phát hành HĐĐT thất bại: ' . ($invoice->error_message ?? ''), 'error');
        }

        return redirect()->back();
    }

    public function batchIssue(BatchIssueEInvoiceRequest $request)
    {
        abort_if(Gate::denies('manage_einvoices'), 403);

        $validated = $request->validated();
        $summary = $this->eInvoiceService->batchIssueForDate($validated['date'] ?? null);

        if ($request->expectsJson()) {
            return response()->json($summary);
        }

        toast(
            sprintf(
                'Phát hành HĐĐT cuối ngày (%s): thành công %d/%d đơn (lỗi: %d).',
                $summary['date'],
                $summary['issued'],
                $summary['total_candidates'],
                $summary['failed']
            ),
            $summary['failed'] > 0 ? 'warning' : 'success'
        );

        return redirect()->route('einvoices.index', ['date' => $summary['date']]);
    }

    public function cancel(CancelEInvoiceRequest $request, EInvoice $einvoice)
    {
        abort_if(Gate::denies('manage_einvoices'), 403);

        $validated = $request->validated();
        $updated = $this->eInvoiceService->cancelInvoice($einvoice, (string) $validated['reason']);

        if ($request->expectsJson()) {
            return response()->json([
                'einvoice_id' => $updated->id,
                'status' => $updated->status,
                'error_message' => $updated->error_message,
            ], $updated->status === EInvoice::STATUS_CANCELLED ? 200 : 422);
        }

        if ($updated->status === EInvoice::STATUS_CANCELLED) {
            toast('Đã hủy hóa đơn điện tử #' . ($updated->number ?: $updated->id) . '!', 'info');
        } else {
            toast('Hủy HĐĐT thất bại: ' . ($updated->error_message ?? ''), 'error');
        }

        return redirect()->back();
    }
}
