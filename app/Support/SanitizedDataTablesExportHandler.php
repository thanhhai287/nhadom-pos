<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Yajra\DataTables\Services\DataTablesExportHandler;

/**
 * Handler xuất Excel của Yajra DataTables (nút "Xuất Excel" phía server) có chống formula injection.
 *
 * Dùng trong một DataTable bằng:
 *     protected string $exportClass = \App\Support\SanitizedDataTablesExportHandler::class;
 *
 * Mọi ô chuỗi đi qua {@see SpreadsheetSanitizer::cell()}; riêng chuỗi chỉ là số/tiền đã định dạng
 * (vd. "-15.000 ₫") được giữ nguyên vì Excel không coi đó là công thức.
 */
class SanitizedDataTablesExportHandler extends DataTablesExportHandler
{
    private const FORMATTED_NUMBER = '/\A[-+]?[\d.,\s]+(?:\s?(?:₫|đ|%|VND))?\z/u';

    /**
     * @return Collection|LazyCollection
     */
    public function collection()
    {
        return parent::collection()->map(static function ($row) {
            if (!is_array($row)) {
                return $row;
            }

            return array_map(static function ($value) {
                if (is_string($value) && preg_match(self::FORMATTED_NUMBER, $value) === 1) {
                    return $value;
                }

                return SpreadsheetSanitizer::cell($value);
            }, $row);
        });
    }
}
