<?php

namespace Modules\Sale\DataTables;

use Carbon\Carbon;
use Modules\Sale\Entities\Sale;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Html\Editor\Editor;
use Yajra\DataTables\Html\Editor\Fields;
use Yajra\DataTables\Services\DataTable;

class SalesDataTable extends DataTable
{
    /**
     * Xuất Excel phía server có chống formula injection (ô bắt đầu bằng = + - @ ...).
     */
    protected string $exportClass = \App\Support\SanitizedDataTablesExportHandler::class;


    public function dataTable($query) {
        return datatables()
            ->eloquent($query)
            ->addColumn('total_amount', function ($data) {
                return format_currency($data->total_amount);
            })
            ->addColumn('paid_amount', function ($data) {
                return format_currency($data->paid_amount);
            })
            ->addColumn('payment_method', function ($data) {
                return format_payment_method_vi($data->payment_method);
            })
//            ->addColumn('payment_status', function ($data) {
//                return view('sale::partials.payment-status', compact('data'));
//            })
            ->addColumn('date', function ($data) {
                return Carbon::parse($data->date)->format('d/m/Y H:i');
            })
            ->addColumn('detail', function ($data) {
                return view('sale::partials.actions', compact('data'));
            })
            ->removeColumn('customer_name')
            ->removeColumn('reference');
    }

    public function query(Sale $model) {
        // Cashiers (without view_all_sales) only see the sales they created.
        $baseQuery = $model->newQuery()->visibleTo(auth()->user());
        if (\Illuminate\Support\Facades\Schema::hasTable('e_invoices')) {
            $baseQuery->with(['issuedEInvoice']);
        }

        if (request()->boolean('due_only')) {
            return $baseQuery
                ->where('status', '!=', 'Cancelled')
                ->where('due_amount', '>', 0)
                ->orderBy('date', 'desc')
                ->orderBy('id', 'desc');
        }

        $start_date = request()->start_date ? Carbon::parse(request()->start_date)->startOfDay()->format('Y-m-d H:i:s') : now()->startOfDay()->format('Y-m-d H:i:s');
        $end_date = request()->end_date ? Carbon::parse(request()->end_date)->endOfDay()->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s');

        return $baseQuery->where('created_at', '>=', $start_date)
                                 ->where('created_at', '<=', $end_date)
                                 ->orderBy('created_at', 'desc');
    }

    public function html() {
        $ajaxUrl = request()->boolean('due_only')
            ? route('sales.index', ['due_only' => 1])
            : '';

        return $this->builder()
            ->setTableId('sales-table')
            ->columns($this->getColumns())
            ->minifiedAjax($ajaxUrl)
            ->dom("<'row align-items-center mb-2'<'col-sm-12 col-md-6'B><'col-sm-12 col-md-6'f>><'nd-table-scroll'tr>")
            ->parameters(['language' => ['url' => '/js/datatables-vi.json']])
            ->orderBy(1)->paging(false);

    }

    protected function getColumns() {
        return [
            Column::computed('total_amount')
                ->title('Tổng cộng')
                ->className('text-center align-middle'),

            Column::computed('paid_amount')
                ->title('Đã thanh toán')
                ->className('text-center align-middle'),

            Column::computed('payment_method')
                ->title('Phương thức thanh toán')
                ->className('text-center align-middle'),

//            Column::computed('payment_status')
//                ->className('text-center align-middle'),
            Column::computed('date')
                ->title('Ngày')
                ->className('text-center align-middle'),
            Column::computed('detail')
                ->title('Thao tác')
                ->exportable(false)
                ->printable(false)
                ->className('text-center align-middle'),

            Column::make('created_at')
                ->visible(false)
        ];
    }

    protected function filename(): string {
        return 'Sales_' . date('YmdHis');
    }
}
