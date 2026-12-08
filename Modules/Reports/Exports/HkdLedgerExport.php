<?php

namespace Modules\Reports\Exports;

use App\Support\SpreadsheetSanitizer;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Modules\Reports\Contracts\LedgerTemplate;

class HkdLedgerExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
{
    /**
     * @param Collection<int, array<string, mixed>> $rows
     * @param array<string, mixed> $totals
     */
    public function __construct(
        private readonly LedgerTemplate $template,
        private readonly Collection $rows,
        private readonly array $totals
    ) {
    }

    public function title(): string
    {
        return mb_substr($this->template->title(), 0, 31, 'UTF-8');
    }

    public function headings(): array
    {
        return array_map(
            static fn (array $col): string => (string) $col['label'],
            $this->template->columns()
        );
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
        $columns = $this->template->columns();
        $data = [];

        foreach ($this->rows as $row) {
            $line = [];
            foreach ($columns as $col) {
                $key = $col['key'];
                $type = $col['type'] ?? 'text';
                $val = $row[$key] ?? ($type === 'money' ? 0 : '');
                $line[] = $type === 'money' ? (int) $val : (string) $val;
            }
            $data[] = $line;
        }

        // Totals row aligned strictly to LedgerTemplate::columns()
        $totalLine = [];
        foreach ($columns as $col) {
            $key = $col['key'];
            $type = $col['type'] ?? 'text';
            $val = $this->totals[$key] ?? ($type === 'money' ? 0 : '');
            $totalLine[] = $type === 'money' ? (int) $val : (string) $val;
        }
        $data[] = $totalLine;

        // Disclaimer row
        $disclaimerLine = array_fill(0, count($columns), '');
        if (!empty($disclaimerLine)) {
            $disclaimerLine[0] = 'LƯU Ý';
            if (count($disclaimerLine) > 1) {
                $disclaimerLine[1] = $this->template->disclaimer();
            }
        }
        $data[] = $disclaimerLine;

        return $data;
    }
}
