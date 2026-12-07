<?php

namespace Modules\Sale\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Sale\Entities\Voucher;

class VouchersExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        private readonly array $filters = []
    ) {
    }

    public function query(): Builder
    {
        $query = Voucher::query()->orderByDesc('id');

        return self::applyFilters($query, $this->filters);
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function applyFilters(Builder $query, array $filters): Builder
    {
        if (!empty($filters['discount_type']) && in_array($filters['discount_type'], [Voucher::DISCOUNT_TYPE_AMOUNT, Voucher::DISCOUNT_TYPE_PERCENT], true)) {
            $query->where('discount_type', $filters['discount_type']);
        }

        if (!empty($filters['status'])) {
            $status = (string) $filters['status'];
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            } elseif ($status === 'expired') {
                $query->whereNotNull('ends_at')->where('ends_at', '<', now());
            } elseif ($status === 'exhausted') {
                $query->whereNotNull('usage_limit_total')->whereColumn('used_count', '>=', 'usage_limit_total');
            }
        }

        if (!empty($filters['prefix'])) {
            $escapedPrefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtoupper(trim((string) $filters['prefix'])));
            $query->where('code', 'like', $escapedPrefix . '%');
        }

        $keyword = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($keyword !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $query->where(function (Builder $sub) use ($escaped) {
                $sub->where('code', 'like', '%' . strtoupper($escaped) . '%')
                    ->orWhere('name', 'like', '%' . $escaped . '%');
            });
        }

        return $query;
    }

    public function headings(): array
    {
        return [
            'Mã Voucher',
            'Tên chương trình',
            'Loại giảm',
            'Giá trị giảm',
            'Giảm tối đa (₫)',
            'Đơn tối thiểu (₫)',
            'Đã dùng',
            'Giới hạn tổng',
            'Giới hạn / khách',
            'Cộng dồn KM',
            'Bắt đầu',
            'Kết thúc',
            'Trạng thái',
        ];
    }

    /**
     * @param Voucher $voucher
     */
    public function map($voucher): array
    {
        $isPercent = $voucher->discount_type === Voucher::DISCOUNT_TYPE_PERCENT;
        $statusLabel = !$voucher->is_active
            ? 'Tạm ngưng'
            : (($voucher->ends_at !== null && $voucher->ends_at->isPast())
                ? 'Đã hết hạn'
                : (($voucher->usage_limit_total !== null && (int) $voucher->used_count >= (int) $voucher->usage_limit_total)
                    ? 'Hết lượt'
                    : 'Đang hoạt động'));

        return [
            (string) $voucher->code,
            (string) $voucher->name,
            $isPercent ? 'Theo %' : 'Số tiền (₫)',
            (int) round($voucher->discount_value),
            $voucher->max_discount_amount !== null ? (int) round($voucher->max_discount_amount) : '',
            (int) round($voucher->min_order_amount ?? 0),
            (int) ($voucher->used_count ?? 0),
            $voucher->usage_limit_total ?? '',
            $voucher->usage_limit_per_customer ?? '',
            $voucher->is_stackable ? 'Có' : 'Không',
            $voucher->starts_at ? $voucher->starts_at->format('d/m/Y H:i') : '',
            $voucher->ends_at ? $voucher->ends_at->format('d/m/Y H:i') : '',
            $statusLabel,
        ];
    }
}
