<?php

namespace Modules\PurchasesReturn\DataTables;

use Carbon\Carbon;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class PurchaseReturnsDataTable extends DataTable
{
    /**
     * Xuất Excel phía server có chống formula injection (ô bắt đầu bằng = + - @ ...).
     */
    protected string $exportClass = \App\Support\SanitizedDataTablesExportHandler::class;

    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)
            ->addColumn('date_formatted', fn ($data) => $data->date ? Carbon::parse($data->date)->format('d/m/Y') : '—')
            ->addColumn('total_amount', function ($data) {
                return format_currency($data->total_amount);
            })
            ->addColumn('paid_amount', function ($data) {
                return format_currency($data->paid_amount);
            })
            ->addColumn('due_amount', function ($data) {
                return format_currency($data->due_amount);
            })
            ->addColumn('status', function ($data) {
                return view('purchasesreturn::partials.status', compact('data'));
            })
            ->addColumn('payment_status', function ($data) {
                return view('purchasesreturn::partials.payment-status', compact('data'));
            })
            ->addColumn('action', function ($data) {
                return view('purchasesreturn::partials.actions', compact('data'));
            });
    }

    public function query(PurchaseReturn $model)
    {
        return $model->newQuery();
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('purchase-returns-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row align-items-center mb-2'<'col-sm-12 col-md-3 mb-2 mb-md-0'l><'col-sm-12 col-md-5 mb-2 mb-md-0'B><'col-sm-12 col-md-4'f>><'nd-table-scroll'tr><'row align-items-center mt-2'<'col-sm-12 col-md-5 mb-2 mb-md-0'i><'col-sm-12 col-md-7'p>>")
            ->parameters(['language' => ['url' => '/js/datatables-vi.json']])
            ->orderBy(9)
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
            Column::computed('date_formatted')
                ->title('Ngày trả')
                ->className('text-center align-middle'),

            Column::make('reference')
                ->title('Mã phiếu trả')
                ->className('text-center align-middle'),

            Column::make('supplier_name')
                ->title('Nhà cung cấp')
                ->className('text-center align-middle'),

            Column::computed('status')
                ->title('Trạng thái')
                ->className('text-center align-middle'),

            Column::computed('total_amount')
                ->title('Tổng tiền')
                ->className('text-center align-middle'),

            Column::computed('paid_amount')
                ->title('Đã nhận')
                ->className('text-center align-middle'),

            Column::computed('due_amount')
                ->title('Còn lại')
                ->className('text-center align-middle'),

            Column::computed('payment_status')
                ->title('TT Thanh toán')
                ->className('text-center align-middle'),

            Column::computed('action')
                ->title('Thao tác')
                ->exportable(false)
                ->printable(false)
                ->className('text-center align-middle'),

            Column::make('created_at')
                ->visible(false),
        ];
    }

    protected function filename(): string
    {
        return 'PurchaseReturns_' . date('YmdHis');
    }
}
