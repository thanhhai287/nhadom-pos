<?php

namespace Modules\Reports\Exports;

use App\Support\SpreadsheetSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class EndOfDayReportExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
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
        return 'Bao cao cuoi ngay';
    }

    public function headings(): array
    {
        return [
            'Nhóm chỉ tiêu',
            'Chỉ tiêu / Chứng từ',
            'Chi tiết',
            'Giá trị (VNĐ / SL)',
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
        $s = $this->report['summary'] ?? [];
        $f = $this->report['filters'] ?? [];

        $rows = [
            ['Kỳ báo cáo', 'Từ ngày - Đến ngày', ($f['start_date'] ?? '') . ' -> ' . ($f['end_date'] ?? ''), ''],
            ['Tổng hợp bán hàng', 'Số đơn bán hoàn tất', '', (int) ($s['orders_count'] ?? 0)],
            ['Tổng hợp bán hàng', 'Doanh thu bán hàng', '', (int) ($s['gross_sales'] ?? 0)],
            ['Tổng hợp bán hàng', 'Trả hàng bán (' . ((int) ($s['returns_count'] ?? 0)) . ' phiếu)', '', (int) ($s['returns_amount'] ?? 0)],
            ['Tổng hợp bán hàng', 'Doanh thu thuần', '', (int) ($s['net_sales_revenue'] ?? 0)],
            ['Tổng hợp bán hàng', 'Ghi nợ khách hàng phát sinh', '', (int) ($s['credit_sales_due'] ?? 0)],
        ];

        foreach (($this->report['collected_by_method'] ?? []) as $methodRow) {
            $rows[] = [
                'Thực thu theo phương thức',
                (string) $methodRow['label'],
                sprintf(
                    'Thu đơn bán: %s | Thu nợ: %s',
                    number_format((int) $methodRow['sale_receipts'], 0, ',', '.'),
                    number_format((int) $methodRow['debt_collections'], 0, ',', '.')
                ),
                (int) $methodRow['total'],
            ];
        }

        $rows[] = ['Thực thu theo phương thức', 'Tổng khoản thu nợ khách hàng', '', (int) ($s['debt_collections_total'] ?? 0)];
        $rows[] = ['Thực thu theo phương thức', 'Tổng thực thu mọi phương thức', '', (int) ($s['total_collected'] ?? 0)];

        foreach (($this->report['payment_vouchers'] ?? []) as $pv) {
            $rows[] = [
                'Phiếu chi Sổ quỹ',
                $pv['code'] . ' - ' . $pv['type_name'],
                $pv['voucher_date'] . ' | ' . $pv['account_name'] . ($pv['note'] !== '' ? ' | ' . $pv['note'] : ''),
                (int) $pv['amount'],
            ];
        }

        $rows[] = ['Phiếu chi Sổ quỹ', 'Tổng chi trong kỳ', '', (int) ($s['total_payment_vouchers'] ?? 0)];
        $rows[] = ['Cân đối dòng tiền', 'Chênh lệch Thu - Chi thực tế', '', (int) ($s['net_cash_in_out'] ?? 0)];

        return $rows;
    }
}
