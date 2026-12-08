<?php

namespace Modules\Reports\Exports;

use App\Support\SpreadsheetSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class InventoryMovementReportExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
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
        return 'Xuat nhap ton';
    }

    public function headings(): array
    {
        $canViewCost = !empty($this->report['can_view_cost']);

        $headings = [
            'Mã sản phẩm',
            'Tên sản phẩm',
            'Danh mục',
            'ĐVT',
            'Tồn đầu kỳ',
            'Nhập trong kỳ',
            'Xuất trong kỳ',
            'Tồn cuối kỳ',
        ];

        if ($canViewCost) {
            $headings[] = 'Giá vốn đơn vị (₫)';
            $headings[] = 'Giá trị tồn cuối kỳ (₫)';
        }

        return $headings;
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
        $canViewCost = !empty($this->report['can_view_cost']);
        $rows = [];

        foreach (($this->report['rows'] ?? []) as $r) {
            $line = [
                (string) ($r['product_code'] ?? ''),
                (string) $r['product_name'],
                (string) $r['category_name'],
                (string) $r['unit_name'],
                (int) $r['opening_qty'],
                (int) $r['in_qty'],
                (int) $r['out_qty'],
                (int) $r['closing_qty'],
            ];

            if ($canViewCost) {
                $line[] = (int) ($r['unit_cost'] ?? 0);
                $line[] = (int) ($r['closing_value'] ?? 0);
            }

            $rows[] = $line;
        }

        $t = $this->report['totals'] ?? [];
        $summaryRow = [
            '',
            'TỔNG CỘNG',
            '',
            '',
            (int) ($t['opening_qty'] ?? 0),
            (int) ($t['in_qty'] ?? 0),
            (int) ($t['out_qty'] ?? 0),
            (int) ($t['closing_qty'] ?? 0),
        ];

        if ($canViewCost) {
            $summaryRow[] = '';
            $summaryRow[] = (int) ($t['closing_value'] ?? 0);
        }

        $rows[] = $summaryRow;

        return $rows;
    }
}
