<?php

namespace Modules\Adjustment\DataTables;

use Carbon\Carbon;
use Modules\Adjustment\Entities\Adjustment;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class AdjustmentsDataTable extends DataTable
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
            ->addColumn('action', function ($data) {
                return view('adjustment::partials.actions', compact('data'));
            });
    }

    public function query(Adjustment $model)
    {
        return $model->newQuery()->withCount('adjustedProducts');
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('adjustments-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row align-items-center mb-2'<'col-sm-12 col-md-3 mb-2 mb-md-0'l><'col-sm-12 col-md-5 mb-2 mb-md-0'B><'col-sm-12 col-md-4'f>><'nd-table-scroll'tr><'row align-items-center mt-2'<'col-sm-12 col-md-5 mb-2 mb-md-0'i><'col-sm-12 col-md-7'p>>")
            ->parameters(['language' => ['url' => '/js/datatables-vi.json']])
            ->orderBy(4)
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
                ->title('Ngày')
                ->className('text-center align-middle'),

            Column::make('reference')
                ->title('Mã phiếu')
                ->className('text-center align-middle'),

            Column::make('adjusted_products_count')
                ->title('Số sản phẩm')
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
        return 'Adjustments_' . date('YmdHis');
    }
}
