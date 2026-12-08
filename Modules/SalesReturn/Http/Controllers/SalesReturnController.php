<?php

namespace Modules\SalesReturn\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\DataTables\SaleReturnsDataTable;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Http\Requests\StoreInvoiceSaleReturnRequest;
use Modules\SalesReturn\Services\SaleReturnService;

class SalesReturnController extends Controller
{
    public function __construct(
        private readonly SaleReturnService $saleReturnService
    ) {
    }

    public function index(SaleReturnsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_sale_returns'), 403);

        return $dataTable->render('salesreturn::index');
    }

    public function create(Request $request)
    {
        abort_if(Gate::denies('create_sale_returns'), 403);

        $selectedSale = null;
        $returnableLines = [];
        $searchError = null;
        $searchReference = trim((string) $request->query('reference', ''));

        if ($request->filled('sale_id')) {
            $selectedSale = Sale::with(['saleDetails', 'user'])->find((int) $request->query('sale_id'));
            if (!$selectedSale) {
                $searchError = 'Không tìm thấy hóa đơn gốc theo mã đã chọn.';
            }
        } elseif ($searchReference !== '') {
            $selectedSale = Sale::with(['saleDetails', 'user'])
                ->where('reference', $searchReference)
                ->first();

            if (!$selectedSale) {
                $searchError = sprintf('Không tìm thấy hóa đơn bán hàng có mã "%s".', $searchReference);
            }
        }

        if ($selectedSale) {
            $searchReference = $selectedSale->reference;
            $returnableLines = array_values($this->saleReturnService->buildReturnableLines($selectedSale));
        }

        $recentSales = Sale::query()
            ->where('status', 'Completed')
            ->latest('id')
            ->limit(15)
            ->get(['id', 'reference', 'date', 'customer_name', 'total_amount']);

        return view('salesreturn::create', compact(
            'selectedSale',
            'returnableLines',
            'searchReference',
            'searchError',
            'recentSales'
        ));
    }

    public function storeFromSale(StoreInvoiceSaleReturnRequest $request)
    {
        abort_if(Gate::denies('create_sale_returns'), 403);

        $validated = $request->validated();
        $sale = Sale::findOrFail((int) $validated['sale_id']);

        $saleReturn = $this->saleReturnService->createFromSale($sale, $validated, $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'sale_return_id' => $saleReturn->id,
                'reference' => $saleReturn->reference,
                'sale_id' => $saleReturn->sale_id,
                'total_refund' => (int) round($saleReturn->total_amount),
                'due_reduction' => (int) round($saleReturn->due_reduction_amount),
                'points_restored' => (int) $saleReturn->points_restored,
                'points_restored_amount' => (int) round($saleReturn->points_restored_amount),
                'cash_refund' => (int) round($saleReturn->saleReturnPayments->sum('amount')),
                'refund_method' => $saleReturn->refund_method,
                'cash_shift_id' => $saleReturn->cash_shift_id,
            ], 201);
        }

        toast('Đã lập phiếu trả hàng thành công!', 'success');

        if (Gate::allows('show_sale_returns')) {
            return redirect()->route('sale-returns.show', $saleReturn->id);
        }

        if (Gate::allows('access_sale_returns')) {
            return redirect()->route('sale-returns.index');
        }

        return redirect()->route('sale-returns.create', ['sale_id' => $sale->id]);
    }

    public function show(SaleReturn $sale_return)
    {
        abort_if(Gate::denies('show_sale_returns'), 403);

        $sale_return->load(['saleReturnDetails', 'saleReturnPayments', 'sale', 'user']);
        $customer = $sale_return->customer_id ? Customer::find($sale_return->customer_id) : null;

        return view('salesreturn::show', compact('sale_return', 'customer'));
    }

    public function destroy(SaleReturn $sale_return)
    {
        abort_if(Gate::denies('delete_sale_returns'), 403);

        // A completed return already moved stock, reduced the original sale's debt, restored/deducted loyalty
        // points and paid money out. Deleting it would silently leave all of that behind, so it is refused.
        if ($sale_return->status === 'Completed') {
            toast('Không thể xóa phiếu trả hàng đã hoàn tất vì đã nhập lại kho, hoàn tiền và cập nhật công nợ/điểm của khách.', 'error');

            return redirect()->route('sale-returns.index');
        }

        $sale_return->delete();

        toast('Đã xóa phiếu trả hàng!', 'warning');

        return redirect()->route('sale-returns.index');
    }
}
