<?php

namespace App\Support;

/**
 * Chống "CSV/Excel formula injection" khi xuất file.
 *
 * PhpSpreadsheet (DefaultValueBinder) coi mọi chuỗi bắt đầu bằng "=" là công thức,
 * và Excel/LibreOffice còn thực thi chuỗi bắt đầu bằng "+", "-", "@", tab, CR.
 * Dữ liệu do người dùng nhập (tên khách, tên sản phẩm, ghi chú…) phải đi qua
 * {@see cell()} trước khi ghi ra file xuất.
 *
 * Chỉ CHUỖI mới bị xử lý; số (int/float) giữ nguyên để Excel vẫn tính toán được.
 */
final class SpreadsheetSanitizer
{
    private const DANGEROUS_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    public static function cell(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        if (in_array($value[0], self::DANGEROUS_PREFIXES, true)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Áp dụng {@see cell()} cho từng phần tử của một dòng (giữ nguyên key).
     *
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    public static function row(array $row): array
    {
        return array_map(static fn ($value) => self::cell($value), $row);
    }
}
