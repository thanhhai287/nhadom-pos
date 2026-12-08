<?php

namespace Modules\Reports\Exports;

use App\Support\SpreadsheetSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class TaxDeclarationSummaryExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
{
    /**
     * @param array<string, mixed> $summary
     */
    public function __construct(
        private readonly array $summary
    ) {
    }

    public function title(): string
    {
        return 'Tong hop phuc vu ke khai';
    }

    public function headings(): array
    {
        return [
            'Mã nhóm ngành',
            'Tên nhóm ngành thuế',
            'Doanh thu bán hàng (₫)',
            'Giảm trừ / Trả hàng (₫)',
            'Doanh thu thuần (₫)',
            '% GTGT cấu hình',
            'GTGT ước tính tham khảo (₫)',
            '% TNCN cấu hình',
            'TNCN ước tính tham khảo (₫)',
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

        foreach (($this->summary['industry_groups'] ?? []) as $g) {
            $rows[] = [
                (string) $g['group_code'],
                (string) $g['group_name'],
                (int) $g['gross_revenue'],
                (int) $g['return_amount'],
                (int) $g['net_revenue'],
                (float) $g['vat_rate'],
                (int) $g['estimated_vat'],
                (float) $g['pit_rate'],
                (int) $g['estimated_pit'],
                (int) $g['estimated_total_tax'],
            ];
        }

        $t = $this->summary['totals'] ?? [];
        $rows[] = [
            'TỔNG CỘNG',
            '',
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
            'LƯU Ý MẪU SỔ',
            (string) ($this->summary['disclaimer'] ?? ''),
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
        ];

        $rows[] = [
            'LƯU Ý XML ETAX',
            (string) ($this->summary['xml_etax_note'] ?? ''),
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
