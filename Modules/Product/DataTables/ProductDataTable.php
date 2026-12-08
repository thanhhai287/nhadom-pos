<?php

namespace Modules\Product\DataTables;

use Illuminate\Support\Facades\Gate;
use Modules\Product\Entities\Product;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Html\Editor\Editor;
use Yajra\DataTables\Html\Editor\Fields;
use Yajra\DataTables\Services\DataTable;

class ProductDataTable extends DataTable
{
    /**
     * Xuất Excel phía server có chống formula injection (ô bắt đầu bằng = + - @ ...).
     */
    protected string $exportClass = \App\Support\SanitizedDataTablesExportHandler::class;


    public function dataTable($query)
    {
        $table = datatables()
            ->eloquent($query)->with('category')
            ->addColumn('action', function ($data) {
                return view('product::products.partials.actions', compact('data'));
            })
            ->addColumn('product_image', function ($data) {
                $url = $data->getFirstMediaUrl('images', 'thumb');
                return '<img src="'.$url.'" border="0" width="50" class="img-thumbnail" align="center"/>';
            })
            ->addColumn('product_price', function ($data) {
                return format_currency($data->product_price);
            })
            ->addColumn('product_stock', function ($data) {
                $stockText = e($data->formatted_stock);
                $url = route('products.stock-card', $data->id);
                $qty = (int) ($data->product_quantity ?? 0);
                $alert = (int) ($data->product_stock_alert ?? 0);

                $badge = '';
                if ($qty <= 0) {
                    $badge = ' <span class="badge badge-danger ml-1">Hết hàng</span>';
                } elseif ($qty <= $alert) {
                    $badge = ' <span class="badge badge-warning ml-1">Sắp hết</span>';
                }

                return '<a href="' . $url . '" class="font-weight-bold" title="Xem thẻ kho">' . $stockText . '</a>' . $badge;
            })
            ->addColumn('online_status', function ($data) {
                $isOnline = (bool) ($data->is_online ?? false);
                if (!Gate::allows('edit_products')) {
                    return $isOnline
                        ? '<span class="badge badge-success">Đang bán /shop</span>'
                        : '<span class="badge badge-secondary">Ẩn trên /shop</span>';
                }

                $url = route('products.toggle-online', $data->id);
                $csrf = csrf_token();
                $btnClass = $isOnline ? 'btn-success' : 'btn-outline-secondary';
                $label = $isOnline ? 'Đang bán /shop' : 'Bật bán /shop';
                $icon = $isOnline ? 'bi-globe2' : 'bi-eye-slash';

                return '<form action="' . e($url) . '" method="POST" class="d-inline">'
                    . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
                    . '<input type="hidden" name="_method" value="PATCH">'
                    . '<button type="submit" class="btn btn-sm ' . $btnClass . '" title="Bật/tắt bán trên cửa hàng online (/shop)">'
                    . '<i class="bi ' . $icon . ' mr-1" aria-hidden="true"></i>' . $label
                    . '</button></form>';
            })
            ->rawColumns(['product_image', 'product_stock', 'online_status'])
            // Chỉ cho phép tìm kiếm/sắp xếp trên các cột hiển thị công khai: client có thể gửi
            // columns[][data]=product_cost để dò giá vốn qua kết quả lọc/sắp xếp.
            ->whitelist([
                'product_name',
                'product_code',
                'product_barcode',
                'category.category_name',
                'created_at',
            ]);

        if (Gate::allows('view_cost_and_profit')) {
            $table->addColumn('product_cost', function ($data) {
                return format_currency($data->product_cost);
            });
        } else {
            $table->removeColumn('product_cost');
        }

        return $table;
    }

    public function query(Product $model)
    {
        $query = $model->newQuery()->with(['category', 'units']);

        return \Modules\Product\Exports\ProductsExport::applyFilters($query, [
            'category_id' => request()->query('category_id'),
            'stock_filter' => request()->query('stock_filter'),
            'online_filter' => request()->query('online_filter'),
            'q' => request()->query('q'),
        ]);
    }

    public function html()
    {
        $ajaxUrl = route('products.index', array_filter([
            'category_id' => request()->query('category_id'),
            'stock_filter' => request()->query('stock_filter'),
            'online_filter' => request()->query('online_filter'),
            'q' => request()->query('q'),
        ], static fn ($val) => $val !== null && $val !== ''));

        return $this->builder()
                    ->setTableId('product-table')
                    ->columns($this->getColumns())
                    ->minifiedAjax($ajaxUrl)
                    ->dom("<'row align-items-center mb-2'<'col-sm-12 col-md-6'B><'col-sm-12 col-md-6'f>><'nd-table-scroll'tr>")
                    ->parameters(['language' => ['url' => '/js/datatables-vi.json']])
                    ->orderBy(2)->paging(false);

    }

    protected function getColumns()
    {
        $columns = [
            Column::computed('product_image')
                ->title('Ảnh')
                ->className('text-center align-middle'),

            Column::make('product_name')
                ->title('Tên sản phẩm')
                ->className('text-center align-middle'),

            Column::computed('product_price')
                ->title('Giá bán')
                ->className('text-center align-middle'),
        ];

        if (Gate::allows('view_cost_and_profit')) {
            $columns[] = Column::computed('product_cost')
                ->title('Giá vốn')
                ->className('text-center align-middle');
        }

        $columns[] = Column::computed('product_stock')
            ->title('Tồn kho')
            ->className('text-center align-middle');

        $columns[] = Column::make('category.category_name')
            ->title('Phân loại')
            ->className('text-center align-middle');

        $columns[] = Column::computed('online_status')
            ->title('Cửa hàng /shop')
            ->exportable(false)
            ->printable(false)
            ->className('text-center align-middle');

        $columns[] = Column::computed('action')
            ->title('Thao tác')
            ->exportable(false)
            ->printable(false)
            ->className('text-center align-middle');

        $columns[] = Column::make('created_at')
            ->visible(false);

        return $columns;
    }

    /**
     * Get filename for export.
     *
     * @return string
     */
    protected function filename(): string
    {
        return 'Product_' . date('YmdHis');
    }
}
