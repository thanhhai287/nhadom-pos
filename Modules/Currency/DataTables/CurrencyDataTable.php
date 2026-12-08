<?php

namespace Modules\Currency\DataTables;

use Modules\Currency\Entities\Currency;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class CurrencyDataTable extends DataTable
{
    /**
     * Xuất Excel phía server có chống formula injection (ô bắt đầu bằng = + - @ ...).
     */
    protected string $exportClass = \App\Support\SanitizedDataTablesExportHandler::class;

    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)
            ->addColumn('action', function ($data) {
                return view('currency::partials.actions', compact('data'));
            });
    }

    public function query(Currency $model)
    {
        return $model->newQuery();
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('currency-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row align-items-center mb-2'<'col-sm-12 col-md-3 mb-2 mb-md-0'l><'col-sm-12 col-md-5 mb-2 mb-md-0'B><'col-sm-12 col-md-4'f>><'nd-table-scroll'tr><'row align-items-center mt-2'<'col-sm-12 col-md-5 mb-2 mb-md-0'i><'col-sm-12 col-md-7'p>>")
            ->parameters(['language' => ['url' => '/js/datatables-vi.json']])
            ->orderBy(6)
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
            Column::make('currency_name')
                ->title('Tên tiền tệ')
                ->className('text-center align-middle'),

            Column::make('code')
                ->title('Mã tiền tệ')
                ->className('text-center align-middle'),

            Column::make('symbol')
                ->title('Ký hiệu')
                ->className('text-center align-middle'),

            Column::make('thousand_separator')
                ->title('Phân cách hàng nghìn')
                ->className('text-center align-middle'),

            Column::make('decimal_separator')
                ->title('Phân cách thập phân')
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
        return 'Currency_' . date('YmdHis');
    }
}
