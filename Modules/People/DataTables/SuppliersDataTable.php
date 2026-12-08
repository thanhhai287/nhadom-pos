<?php

namespace Modules\People\DataTables;

use Modules\People\Entities\Supplier;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class SuppliersDataTable extends DataTable
{
    /**
     * Xuất Excel phía server có chống formula injection (ô bắt đầu bằng = + - @ ...).
     */
    protected string $exportClass = \App\Support\SanitizedDataTablesExportHandler::class;

    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)
            ->editColumn('supplier_email', fn (Supplier $data) => $data->supplier_email ?: '—')
            ->addColumn('area', function (Supplier $data) {
                $parts = array_filter([
                    $data->ward?->name,
                    $data->province?->name ?? $data->city,
                ]);

                return !empty($parts) ? e(implode(', ', $parts)) : '—';
            })
            ->addColumn('action', function ($data) {
                return view('people::suppliers.partials.actions', compact('data'));
            });
    }

    public function query(Supplier $model)
    {
        return $model->newQuery()->with(['province:code,name', 'ward:code,province_code,name']);
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('suppliers-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row align-items-center mb-2'<'col-sm-12 col-md-3 mb-2 mb-md-0'l><'col-sm-12 col-md-5 mb-2 mb-md-0'B><'col-sm-12 col-md-4'f>><'nd-table-scroll'tr><'row align-items-center mt-2'<'col-sm-12 col-md-5 mb-2 mb-md-0'i><'col-sm-12 col-md-7'p>>")
            ->parameters(['language' => ['url' => '/js/datatables-vi.json']])
            ->orderBy(5)
            ->buttons(
                Button::make('excel')
                    ->text('<i class="bi bi-file-earmark-excel-fill"></i> Xuất Excel'),
                Button::make('print')
                    ->text('<i class="bi bi-printer-fill"></i> In'),
                Button::make('reset')
                    ->text('<i class="bi bi-x-circle"></i> Đặt lại'),
                Button::make('reload')
                    ->text('<i class="bi bi-arrow-repeat"></i> Tải lại')
            );
    }

    protected function getColumns()
    {
        return [
            Column::make('supplier_name')
                ->title('Tên nhà cung cấp')
                ->className('text-center align-middle'),

            Column::make('supplier_phone')
                ->title('Số điện thoại')
                ->className('text-center align-middle'),

            Column::make('supplier_email')
                ->title('Email')
                ->className('text-center align-middle'),

            Column::computed('area')
                ->title('Tỉnh/Thành - Xã/Phường')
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
        return 'NhaCungCap_' . date('YmdHis');
    }
}
