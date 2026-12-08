<?php

namespace Modules\People\Exports;

use App\Support\SpreadsheetSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\People\Entities\Customer;

class CustomersExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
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
        $query = Customer::query()
            ->with(['province:code,name', 'ward:code,province_code,name'])
            ->orderBy('id');

        return self::applyFilters($query, $this->filters);
    }

    /**
     * Apply shared customer list filters for DataTables and Excel export.
     *
     * @param array<string, mixed> $filters
     */
    public static function applyFilters(Builder $query, array $filters): Builder
    {
        if (!empty($filters['province_code'])) {
            $query->where('province_code', trim((string) $filters['province_code']));
        }

        if (!empty($filters['ward_code'])) {
            $query->where('ward_code', trim((string) $filters['ward_code']));
        }

        if (!empty($filters['customer_group_id'])) {
            $query->where('customer_group_id', (int) $filters['customer_group_id']);
        }

        $keyword = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($keyword !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $query->where(function (Builder $q) use ($escaped) {
                $q->where('customer_name', 'like', '%' . $escaped . '%')
                    ->orWhere('customer_phone', 'like', '%' . $escaped . '%')
                    ->orWhere('phone_normalized', 'like', '%' . $escaped . '%')
                    ->orWhere('customer_email', 'like', '%' . $escaped . '%');
            });
        }

        return $query;
    }

    public function headings(): array
    {
        return [
            'Tên khách hàng',
            'Số điện thoại',
            'Email',
            'Tỉnh/Thành phố',
            'Xã/Phường',
            'Địa chỉ',
            'Ghi chú',
        ];
    }

    /**
     * @param Customer $customer
     */
    public function map($customer): array
    {
        $phone = ((int) $customer->id === 1 && $customer->phone_normalized === null)
            ? ''
            : (string) ($customer->phone_normalized ?: $customer->customer_phone ?: '');

        return SpreadsheetSanitizer::row([
            (string) $customer->customer_name,
            $phone,
            (string) ($customer->customer_email ?? ''),
            (string) ($customer->province?->name ?? $customer->city ?? ''),
            (string) ($customer->ward?->name ?? ''),
            (string) ($customer->address ?? ''),
            (string) ($customer->note ?? ''),
        ]);
    }
}
