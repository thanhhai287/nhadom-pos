<?php

namespace Modules\Product\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Product\Entities\Product;

class ProductsExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        private readonly array $filters = []
    ) {
    }

    public function query(): Builder
    {
        $query = Product::without(['media'])
            ->with(['category:id,category_name'])
            ->orderBy('id');

        return self::applyFilters($query, $this->filters);
    }

    /**
     * Apply shared product list filters for DataTables and Excel export.
     *
     * @param array<string, mixed> $filters
     */
    public static function applyFilters(Builder $query, array $filters): Builder
    {
        if (!empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        $stockFilter = isset($filters['stock_filter']) ? trim((string) $filters['stock_filter']) : '';
        if ($stockFilter === 'low') {
            $query->where('product_quantity', '>', 0)
                ->whereColumn('product_quantity', '<=', 'product_stock_alert');
        } elseif ($stockFilter === 'out') {
            $query->where('product_quantity', '<=', 0);
        }

        $keyword = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($keyword !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $query->where(function (Builder $q) use ($escaped) {
                $q->where('product_name', 'like', '%' . $escaped . '%')
                    ->orWhere('product_code', 'like', '%' . $escaped . '%')
                    ->orWhere('product_barcode', 'like', '%' . $escaped . '%');
            });
        }

        return $query;
    }

    public function headings(): array
    {
        return [
            'Mã sản phẩm',
            'Mã vạch',
            'Tên sản phẩm',
            'Danh mục',
            'Đơn vị tính',
            'Giá vốn',
            'Giá bán',
            'Tồn kho',
            'Cảnh báo tồn',
            'Ghi chú',
        ];
    }

    /**
     * @param Product $product
     */
    public function map($product): array
    {
        return [
            (string) ($product->product_code ?? ''),
            (string) ($product->product_barcode ?? ''),
            (string) $product->product_name,
            (string) ($product->category?->category_name ?? ''),
            (string) ($product->product_unit ?? 'Cái'),
            (int) round($product->product_cost),
            (int) round($product->product_price),
            (int) $product->product_quantity,
            (int) ($product->product_stock_alert ?? 0),
            (string) ($product->product_note ?? ''),
        ];
    }
}
