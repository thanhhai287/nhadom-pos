<?php

namespace Modules\People\DataTables;

use Modules\People\Entities\Customer;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class CustomersDataTable extends DataTable
{
    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)
            ->editColumn('customer_email', fn (Customer $data) => $data->customer_email ?: '—')
            ->addColumn('area', function (Customer $data) {
                $parts = array_filter([
                    $data->ward?->name,
                    $data->province?->name ?? $data->city,
                ]);

                return !empty($parts) ? e(implode(', ', $parts)) : '—';
            })
            ->addColumn('action', function ($data) {
                return view('people::customers.partials.actions', compact('data'));
            });
    }

    public function query(Customer $model)
    {
        $query = $model->newQuery()->with(['province:code,name', 'ward:code,province_code,name']);

        return \Modules\People\Exports\CustomersExport::applyFilters($query, [
            'province_code' => $this->request()->query('province_code'),
            'ward_code' => $this->request()->query('ward_code'),
            'customer_group_id' => $this->request()->query('customer_group_id'),
            'q' => $this->request()->query('q'),
        ]);
    }

    public function html()
    {
        $ajaxUrl = route('customers.index', array_filter([
            'province_code' => $this->request()->query('province_code'),
            'ward_code' => $this->request()->query('ward_code'),
            'customer_group_id' => $this->request()->query('customer_group_id'),
            'q' => $this->request()->query('q'),
        ], static fn ($val) => $val !== null && $val !== ''));

        return $this->builder()
            ->setTableId('customers-table')
            ->columns($this->getColumns())
            ->minifiedAjax($ajaxUrl)
            ->dom("<'row'<'col-md-3'l><'col-md-5 mb-2'B><'col-md-4'f>> .
                                       'tr' .
                                 <'row'<'col-md-5'i><'col-md-7 mt-2'p>>")
            ->orderBy(5)
            ->buttons(
                Button::make('excel')
                    ->text('<i class="bi bi-file-earmark-excel-fill"></i> Excel'),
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
            Column::make('customer_name')
                ->title('Tên khách hàng')
                ->className('text-center align-middle'),

            Column::make('customer_phone')
                ->title('Số điện thoại')
                ->className('text-center align-middle'),

            Column::make('customer_email')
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
        return 'KhachHang_' . date('YmdHis');
    }
}
