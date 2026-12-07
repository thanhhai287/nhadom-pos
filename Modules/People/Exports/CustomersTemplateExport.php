<?php

namespace Modules\People\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class CustomersTemplateExport implements FromArray, WithHeadings, ShouldAutoSize
{
    public function headings(): array
    {
        return [
            'Tên khách hàng',
            'Số điện thoại',
            'Email',
            'Giới tính',
            'Ngày sinh',
            'Mã Tỉnh/Thành',
            'Mã Xã/Phường',
            'Địa chỉ',
            'Ghi chú',
        ];
    }

    public function array(): array
    {
        return [
            [
                'Nguyễn Văn An',
                '0909123456',
                'an.nguyen@example.com',
                'male',
                '1992-05-20',
                '79',
                '',
                '123 Lê Lợi',
                'Khách hàng thân thiết',
            ],
            [
                'Trần Thị Bích',
                '+84 912 345 678',
                '',
                'female',
                '',
                '',
                '',
                '45 Nguyễn Huệ',
                '',
            ],
        ];
    }
}
