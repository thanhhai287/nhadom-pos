<?php

namespace Modules\PurchasesReturn\DataTables;

use Carbon\Carbon;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class PurchaseReturnPaymentsDataTable extends DataTable
{
    /**
     * Xuất Excel phía server có chống formula injection (ô bắt đầu bằng = + - @ ...).
     */
    protected string $exportClass = \App\Support\SanitizedDataTablesExportHandler::class;

    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)
            ->editColumn('date', fn ($data) => $data->date ? Carbon::parse($data->date)->format('d/m/Y') : '—')
            ->editColumn('payment_method', fn ($data) => format_payment_method_vi($data->payment_method))
            ->addColumn('amount', function ($data) {
                return format_currency($data->amount);
            })
            ->addColumn('action', function ($data) {
                return view('purchasesreturn::payments.partials.actions', compact('data'));
            });
    }

    public function query(PurchaseReturnPayment $model)
    {
        return $model->newQuery()->byPurchaseReturn()->with('purchaseReturn');
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('purchase-return-payments-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row align-items-center mb-2'<'col-sm-12 col-md-3 mb-2 mb-md-0'l><'col-sm-12 col-md-5 mb-2 mb-md-0'B><'col-sm-12 col-md-4'f>><'nd-table-scroll'tr><'row align-items-center mt-2'<'col-sm-12 col-md-5 mb-2 mb-md-0'i><'col-sm-12 col-md-7'p>>")
            ->parameters(['language' => ['url' => '/js/datatables-vi.json']])
            ->orderBy(5)
            ->buttons(
                Button::make('excel')->text('<i class="bi bi-file-earmark-excel-fill"></i> Xuất Excel'),
                Button::make('print')->text('<i class="bi bi-printer-fill"></i> In'),
                Button::make('reset')->text('<i class="bi bi-x-circle"></i> Đặt lại'),
                Button::make('reload')->text('<i class="bi bi-arrow-repeat"></i> Tải lại')
            );
    }

    protected function getColumns()
    {
        return [
            Column::make('date')
                ->title('Ngày thanh toán')
                ->className('align-middle text-center'),

            Column::make('reference')
                ->title('Mã thanh toán')
                ->className('align-middle text-center'),

            Column::computed('amount')
                ->title('Số tiền')
                ->className('align-middle text-center'),

            Column::make('payment_method')
                ->title('Phương thức TT')
                ->className('align-middle text-center'),

            Column::computed('action')
                ->title('Thao tác')
                ->exportable(false)
                ->printable(false)
                ->className('align-middle text-center'),

            Column::make('created_at')
                ->visible(false),
        ];
    }

    protected function filename(): string
    {
        return 'PurchaseReturnPayments_' . date('YmdHis');
    }
}
