<?php

namespace Modules\Reports\Exports;

use App\Support\SpreadsheetSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Modules\Reports\Services\TaxRevenueReportService;

class TaxRevenueReportExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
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
        return 'Doanh thu nhom nganh thue';
    }

    public function headings(): array
    {
        return [
            'Kỳ',
            'Mã nhóm ngành',
            'Tên nhóm ngành thuế',
            'Số đơn',
            'Doanh thu bán (₫)',
            'Giá trị trả hàng (₫)',
            'Doanh thu thuần (₫)',
            '% GTGT cấu hình',
            'Thuế GTGT ước tính tham khảo (₫)',
            '% TNCN cấu hình',
            'Thuế TNCN ước tính tham khảo (₫)',
            'Tổng thuế ước tính tham khảo (₫)',
        ];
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
        $rows = [];

        foreach (($this->report['flat_period_group_rows'] ?? []) as $item) {
            $rows[] = [
                (string) $item['period_label'],
                (string) $item['group_code'],
                (string) $item['group_name'],
                (int) $item['orders_count'],
                (int) $item['gross_revenue'],
                (int) $item['return_amount'],
                (int) $item['net_revenue'],
                (float) $item['vat_rate'],
                (int) $item['estimated_vat'],
                (float) $item['pit_rate'],
                (int) $item['estimated_pit'],
                (int) $item['estimated_total_tax'],
            ];
        }

        $t = $this->report['totals'] ?? [];
        $rows[] = [
            'TỔNG CỘNG',
            '',
            '',
            (int) ($t['orders_count'] ?? 0),
            (int) ($t['gross_revenue'] ?? 0),
            (int) ($t['return_amount'] ?? 0),
            (int) ($t['net_revenue'] ?? 0),
            '',
            (int) ($t['estimated_vat'] ?? 0),
            '',
            (int) ($t['estimated_pit'] ?? 0),
            (int) ($t['estimated_total_tax'] ?? 0),
        ];

        $rows[] = [
            'GHI CHÚ',
            '',
            (string) ($this->report['disclaimer'] ?? TaxRevenueReportService::DISCLAIMER),
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
        ];

        return $rows;
    }
}
