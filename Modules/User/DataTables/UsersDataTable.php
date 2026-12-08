<?php

namespace Modules\User\DataTables;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class UsersDataTable extends DataTable
{
    /**
     * Xuất Excel phía server có chống formula injection (ô bắt đầu bằng = + - @ ...).
     */
    protected string $exportClass = \App\Support\SanitizedDataTablesExportHandler::class;

    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)
            ->addColumn('role', function ($data) {
                return view('user::users.partials.roles', [
                    'roles' => $data->getRoleNames(),
                ]);
            })
            ->addColumn('action', function ($data) {
                return view('user::users.partials.actions', compact('data'));
            })
            ->addColumn('status', function ($data) {
                $statusKey = (int) $data->is_active === 1 ? 'Active' : 'Inactive';
                return Blade::render('<x-status-badge :status="$status" />', ['status' => $statusKey]);
            })
            ->addColumn('image', function ($data) {
                $url = $data->getFirstMediaUrl('avatars');
                return '<img src="' . e($url) . '" alt="Ảnh đại diện" style="width:44px;height:44px;object-fit:cover;" class="img-thumbnail rounded-circle"/>';
            })
            ->rawColumns(['image', 'status']);
    }

    public function query(User $model)
    {
        return $model->newQuery()
            ->with(['roles' => function ($query) {
                $query->select('name')->get();
            }])
            ->where('id', '!=', auth()->id());
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('users-table')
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
            Column::computed('image')
                ->title('Ảnh')
                ->className('text-center align-middle'),

            Column::make('name')
                ->title('Họ và tên')
                ->className('text-center align-middle'),

            Column::make('email')
                ->title('Email')
                ->className('text-center align-middle'),

            Column::computed('role')
                ->title('Vai trò')
                ->className('text-center align-middle'),

            Column::computed('status')
                ->title('Trạng thái')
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
        return 'Users_' . date('YmdHis');
    }
}
