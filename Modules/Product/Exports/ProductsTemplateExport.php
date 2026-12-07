<?php

namespace Modules\Product\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ProductsTemplateExport implements FromArray, WithHeadings, ShouldAutoSize
{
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
            'Tồn đầu kỳ',
            'Cảnh báo tồn',
            'Ghi chú',
        ];
    }

    public function array(): array
    {
        return [
            [
                'SP-MAU-01',
                '8935001100001',
                'Cà phê sữa đá đóng chai',
                'Đồ uống',
                'Chai',
                15000,
                25000,
                30,
                5,
                'Sản phẩm mẫu 1',
            ],
            [
                'SP-MAU-02',
                '8935001100002',
                'Bánh quy bơ hộp thiếc',
                'Bánh kẹo',
                'Hộp',
                42000,
                65000,
                15,
                3,
                'Sản phẩm mẫu 2',
            ],
        ];
    }
}
