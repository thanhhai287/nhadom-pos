<?php

namespace Modules\Reports\Exports;

use App\Support\SpreadsheetSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class ProfitLossReportExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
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
        return 'Bao cao lai lo';
    }

    public function headings(): array
    {
        return [
            'Mã mục',
            'Chỉ tiêu kết quả kinh doanh',
            'Thuyết minh',
            'Số tiền (₫)',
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
        $st = $this->report['statement'] ?? [];

        $rows = [
            ['1', 'Doanh thu bán hàng', sprintf('%d đơn bán hoàn tất', (int) ($st['sales_count'] ?? 0)), (int) ($st['gross_sales_revenue'] ?? 0)],
            ['2', '(-) Giảm trừ doanh thu (Trả hàng bán)', sprintf('%d phiếu trả hàng hoàn tất', (int) ($st['returns_count'] ?? 0)), -(int) ($st['sales_returns'] ?? 0)],
            ['3', '(=) Doanh thu thuần (1 - 2)', 'Doanh thu bán trừ trả hàng bán', (int) ($st['net_revenue'] ?? 0)],
            ['4', 'Giá vốn hàng xuất bán', 'Tính theo cost_price tại thời điểm bán', (int) ($st['sold_cogs'] ?? 0)],
            ['5', '(-) Giá vốn hàng bán bị trả lại', 'Giá vốn thu hồi từ hàng khách trả', -(int) ($st['returned_cogs'] ?? 0)],
            ['6', '(=) Giá vốn hàng bán thuần (4 - 5)', 'COGS thuần', (int) ($st['net_cogs'] ?? 0)],
            ['7', '(=) Lợi nhuận gộp (3 - 6)', sprintf('Tỷ suất lãi gộp: %s%%', $st['gross_margin_percent'] ?? 0), (int) ($st['gross_profit'] ?? 0)],
            ['8', '(-) Chi phí hoạt động (Sổ quỹ affects_pnl = true)', 'Không trừ trùng chi nhập hàng & hoàn tiền trả hàng', -(int) ($st['operating_expenses_total'] ?? 0)],
        ];

        foreach (($st['operating_expenses_by_type'] ?? []) as $exp) {
            $rows[] = [
                '8.' . $exp['type_code'],
                '   • ' . $exp['type_name'],
                sprintf('%d phiếu chi', (int) $exp['vouchers_count']),
                -(int) $exp['amount'],
            ];
        }

        $rows[] = [
            '9',
            '(+) Thu nhập khác (Sổ quỹ affects_pnl = true)',
            'Không tính trùng thu bán hàng & thu hoàn NCC',
            (int) ($st['other_income_total'] ?? 0),
        ];

        foreach (($st['other_income_by_type'] ?? []) as $inc) {
            $rows[] = [
                '9.' . $inc['type_code'],
                '   • ' . $inc['type_name'],
                sprintf('%d phiếu thu', (int) $inc['vouchers_count']),
                (int) $inc['amount'],
            ];
        }

        $rows[] = [
            '10',
            '(=) Lợi nhuận thuần / Lãi ròng (7 - 8 + 9)',
            sprintf('Tỷ suất lãi ròng: %s%%', $st['net_margin_percent'] ?? 0),
            (int) ($st['net_profit'] ?? 0),
        ];

        return $rows;
    }
}
