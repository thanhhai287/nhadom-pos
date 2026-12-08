<?php

namespace Modules\Product\Exports;

use App\Support\SpreadsheetSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Product\Entities\Product;

class ProductsExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    private readonly bool $canViewCost;

    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        private readonly array $filters = [],
        ?bool $canViewCost = null
    ) {
        $this->canViewCost = $canViewCost ?? (auth()->check() ? Gate::allows('view_cost_and_profit') : true);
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

        $onlineFilter = isset($filters['online_filter']) ? trim((string) $filters['online_filter']) : '';
        if ($onlineFilter === 'online') {
            $query->where('is_online', true);
        } elseif ($onlineFilter === 'offline') {
            $query->where('is_online', false);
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
        $headings = [
            'Mã sản phẩm',
            'Mã vạch',
            'Tên sản phẩm',
            'Danh mục',
            'Đơn vị tính',
        ];

        if ($this->canViewCost) {
            $headings[] = 'Giá vốn';
        }

        $headings[] = 'Giá bán';
        $headings[] = 'Tồn kho';
        $headings[] = 'Cảnh báo tồn';
        $headings[] = 'Ghi chú';

        return $headings;
    }

    /**
     * @param Product $product
     */
    public function map($product): array
    {
        // Chuỗi do người dùng nhập phải qua SpreadsheetSanitizer để chống formula injection.
        $row = SpreadsheetSanitizer::row([
            (string) ($product->product_code ?? ''),
            (string) ($product->product_barcode ?? ''),
            (string) $product->product_name,
            (string) ($product->category?->category_name ?? ''),
            (string) ($product->product_unit ?? 'Cái'),
        ]);

        if ($this->canViewCost) {
            $row[] = (int) round($product->product_cost);
        }

        $row[] = (int) round($product->product_price);
        $row[] = (int) $product->product_quantity;
        $row[] = (int) ($product->product_stock_alert ?? 0);
        $row[] = SpreadsheetSanitizer::cell((string) ($product->product_note ?? ''));

        return $row;
    }
}
