<?php

namespace Modules\Product\DataTables;

use Modules\Product\Entities\Product;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Html\Editor\Editor;
use Yajra\DataTables\Html\Editor\Fields;
use Yajra\DataTables\Services\DataTable;

class ProductDataTable extends DataTable
{

    public function dataTable($query)
    {
        return datatables()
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
            ->addColumn('product_cost', function ($data) {
                return format_currency($data->product_cost);
            })
            ->addColumn('product_stock', function ($data) {
                $stockText = e(number_format((int) $data->product_quantity) . ' ' . ($data->product_unit ?: 'Cái'));
                $url = route('products.stock-card', $data->id);
                return '<a href="' . $url . '" class="font-weight-bold" title="Xem thẻ kho">' . $stockText . '</a>';
            })
            ->rawColumns(['product_image', 'product_stock']);
    }

    public function query(Product $model)
    {
        return $model->newQuery()->with('category');
    }

    public function html()
    {
        return $this->builder()
                    ->setTableId('product-table')
                    ->columns($this->getColumns())
                    ->minifiedAjax()
                    ->orderBy(2)->paging(false);

    }

    protected function getColumns()
    {
        return [
            Column::computed('product_image')
                ->title('Ảnh')
                ->className('text-center align-middle'),

            Column::make('product_name')
                ->title('Tên sản phẩm')
                ->className('text-center align-middle'),

            Column::computed('product_price')
                ->title('Giá')
                ->className('text-center align-middle'),
            Column::computed('product_cost')
                ->title('Giá vốn')
                ->className('text-center align-middle'),

            Column::computed('product_stock')
                ->title('Tồn kho')
                ->className('text-center align-middle'),

            Column::make('category.category_name')
                ->title('Phân loại')
                ->className('text-center align-middle'),

            Column::computed('action')
                ->title('')
                ->exportable(false)
                ->printable(false)
                ->className('text-center align-middle'),

            Column::make('created_at')
                ->visible(false)
        ];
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
