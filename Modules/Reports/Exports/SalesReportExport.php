<?php

namespace Modules\Reports\Exports;

use App\Support\SpreadsheetSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class SalesReportExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
{
    /**
     * @param array<string, mixed> $report
     */
    public function __construct(
        private readonly array $report
    ) {
    }

    public function title(): string
    {
        return 'Bao cao ban hang';
    }

    public function headings(): array
    {
        $groupBy = $this->report['filters']['group_by'] ?? 'time';

        return match ($groupBy) {
            'product' => [
                'Mã sản phẩm',
                'Tên sản phẩm',
                'ĐVT',
                'Số đơn',
                'SL bán',
                'SL trả',
                'SL thuần',
                'Doanh thu bán (₫)',
                'Giá trị trả hàng (₫)',
                'Doanh thu thuần (₫)',
            ],
            'category' => [
                'Danh mục',
                'Số đơn',
                'SL bán',
                'SL trả',
                'SL thuần',
                'Doanh thu bán (₫)',
                'Giá trị trả hàng (₫)',
                'Doanh thu thuần (₫)',
            ],
            'staff' => [
                'Nhân viên',
                'Số đơn',
                'Chiết khấu đơn (₫)',
                'Doanh thu bán (₫)',
                'Giá trị trả hàng (₫)',
                'Doanh thu thuần (₫)',
            ],
            'customer' => [
                'Khách hàng',
                'Số điện thoại',
                'Số đơn',
                'Chiết khấu đơn (₫)',
                'Doanh thu bán (₫)',
                'Giá trị trả hàng (₫)',
                'Doanh thu thuần (₫)',
            ],
            default => [
                'Thời gian',
                'Số đơn',
                'Chiết khấu đơn (₫)',
                'Doanh thu bán (₫)',
                'Giá trị trả hàng (₫)',
                'Doanh thu thuần (₫)',
            ],
        };
    }

    public function array(): array
    {
        // Chống formula injection: ô chuỗi bắt đầu bằng = + - @ được thêm dấu ' (số giữ nguyên).
        return array_map(
            static fn (array $row): array => SpreadsheetSanitizer::row($row),
            $this->buildRows()
        );
    }

    private function buildRows(): array
    {
        $groupBy = $this->report['filters']['group_by'] ?? 'time';
        $dataRows = [];

        foreach (($this->report['rows'] ?? []) as $r) {
            $dataRows[] = match ($groupBy) {
                'product' => [
                    (string) ($r['product_code'] ?? ''),
                    (string) $r['dimension_label'],
                    (string) ($r['unit_name'] ?? 'Cái'),
                    (int) $r['orders_count'],
                    (int) $r['sold_qty'],
                    (int) $r['returned_qty'],
                    (int) $r['net_qty'],
                    (int) $r['gross_revenue'],
                    (int) $r['return_amount'],
                    (int) $r['net_revenue'],
                ],
                'category' => [
                    (string) $r['dimension_label'],
                    (int) $r['orders_count'],
                    (int) $r['sold_qty'],
                    (int) $r['returned_qty'],
                    (int) $r['net_qty'],
                    (int) $r['gross_revenue'],
                    (int) $r['return_amount'],
                    (int) $r['net_revenue'],
                ],
                'customer' => [
                    (string) $r['dimension_label'],
                    (string) ($r['customer_phone'] ?? ''),
                    (int) $r['orders_count'],
                    (int) $r['discount_amount'],
                    (int) $r['gross_revenue'],
                    (int) $r['return_amount'],
                    (int) $r['net_revenue'],
                ],
                default => [
                    (string) $r['dimension_label'],
                    (int) $r['orders_count'],
                    (int) $r['discount_amount'],
                    (int) $r['gross_revenue'],
                    (int) $r['return_amount'],
                    (int) $r['net_revenue'],
                ],
            };
        }

        $t = $this->report['totals'] ?? [];
        $dataRows[] = match ($groupBy) {
            'product' => [
                '',
                'TỔNG CỘNG',
                '',
                (int) ($t['orders_count'] ?? 0),
                (int) ($t['sold_qty'] ?? 0),
                (int) ($t['returned_qty'] ?? 0),
                (int) ($t['net_qty'] ?? 0),
                (int) ($t['gross_revenue'] ?? 0),
                (int) ($t['return_amount'] ?? 0),
                (int) ($t['net_revenue'] ?? 0),
            ],
            'category' => [
                'TỔNG CỘNG',
                (int) ($t['orders_count'] ?? 0),
                (int) ($t['sold_qty'] ?? 0),
                (int) ($t['returned_qty'] ?? 0),
                (int) ($t['net_qty'] ?? 0),
                (int) ($t['gross_revenue'] ?? 0),
                (int) ($t['return_amount'] ?? 0),
                (int) ($t['net_revenue'] ?? 0),
            ],
            'customer' => [
                'TỔNG CỘNG',
                '',
                (int) ($t['orders_count'] ?? 0),
                (int) ($t['discount_amount'] ?? 0),
                (int) ($t['gross_revenue'] ?? 0),
                (int) ($t['return_amount'] ?? 0),
                (int) ($t['net_revenue'] ?? 0),
            ],
            default => [
                'TỔNG CỘNG',
                (int) ($t['orders_count'] ?? 0),
                (int) ($t['discount_amount'] ?? 0),
                (int) ($t['gross_revenue'] ?? 0),
                (int) ($t['return_amount'] ?? 0),
                (int) ($t['net_revenue'] ?? 0),
            ],
        };

        return $dataRows;
    }
}
