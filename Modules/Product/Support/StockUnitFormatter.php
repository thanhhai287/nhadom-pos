<?php

namespace Modules\Product\Support;

use Modules\Product\Entities\ProductUnit;

class StockUnitFormatter
{
    /**
     * Format a base-unit stock quantity into a mixed Vietnamese unit string.
     * Example: 71 with units [Thùng: 24, Lốc: 6, Lon: 1] -> "2 thùng 3 lốc 5 lon".
     *
     * @param iterable<int, ProductUnit|array<string, mixed>> $units
     */
    public static function format(int $baseQuantity, iterable $units, ?string $fallbackBaseUnit = 'Cái'): string
    {
        $fallback = trim((string) ($fallbackBaseUnit ?? ''));
        if ($fallback === '') {
            $fallback = 'Cái';
        }

        $byRatio = [];
        foreach ($units as $unit) {
            if ($unit instanceof ProductUnit) {
                $ratio = (int) $unit->ratio;
                $name = trim((string) $unit->unit_name);
            } elseif (is_array($unit)) {
                $ratio = (int) ($unit['ratio'] ?? 0);
                $name = trim((string) ($unit['unit_name'] ?? ''));
            } else {
                continue;
            }

            if ($ratio < 1 || $name === '') {
                continue;
            }

            if (!isset($byRatio[$ratio])) {
                $byRatio[$ratio] = mb_strtolower($name, 'UTF-8');
            }
        }

        if (!isset($byRatio[1])) {
            $byRatio[1] = mb_strtolower($fallback, 'UTF-8');
        }

        krsort($byRatio, SORT_NUMERIC);

        if ($baseQuantity === 0) {
            return '0 ' . $byRatio[1];
        }

        $isNegative = $baseQuantity < 0;
        $remaining = abs($baseQuantity);
        $parts = [];

        foreach ($byRatio as $ratio => $lowerUnitName) {
            if ($remaining <= 0) {
                break;
            }

            $count = intdiv($remaining, (int) $ratio);
            if ($count > 0) {
                $parts[] = number_format($count, 0, ',', '.') . ' ' . $lowerUnitName;
                $remaining %= (int) $ratio;
            }
        }

        if (empty($parts)) {
            $parts[] = '0 ' . $byRatio[1];
        }

        $joined = implode(' ', $parts);

        return $isNegative ? ('-' . $joined) : $joined;
    }
}
