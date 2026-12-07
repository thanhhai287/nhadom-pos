<?php

namespace Modules\Reports\Ledgers;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Reports\Contracts\LedgerTemplate;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Modules\Setting\Entities\TaxIndustryGroup;

class ConfigurableSalesRevenueLedger implements LedgerTemplate
{
    public const KEY = 'sales_revenue';

    public const DISCLAIMER = 'Mẫu khung tham khảo — cần kế toán đối chiếu mẫu sổ hiện hành trước khi nộp chính thức';

    /** @var Collection<int, TaxIndustryGroup>|null */
    private ?Collection $cachedActiveGroups = null;

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Sổ chi tiết doanh thu bán hàng hóa, dịch vụ';
    }

    public function disclaimer(): string
    {
        return self::DISCLAIMER;
    }

    public function columns(): array
    {
        $cols = [
            ['key' => 'record_date', 'label' => 'Ngày ghi sổ', 'align' => 'center', 'type' => 'text'],
            ['key' => 'voucher_code', 'label' => 'Số chứng từ', 'align' => 'left', 'type' => 'text'],
            ['key' => 'voucher_date', 'label' => 'Ngày chứng từ', 'align' => 'center', 'type' => 'text'],
            ['key' => 'cash_voucher_code', 'label' => 'Phiếu quỹ đối ứng', 'align' => 'left', 'type' => 'text'],
            ['key' => 'description', 'label' => 'Diễn giải', 'align' => 'left', 'type' => 'text'],
            ['key' => 'tax_group_label', 'label' => 'Nhóm ngành thuế', 'align' => 'left', 'type' => 'text'],
        ];

        foreach ($this->getConfiguredGroups() as $group) {
            $cols[] = [
                'key' => 'tax_group_' . $group->id,
                'label' => 'DT thuần: ' . $group->name . ' (₫)',
                'align' => 'right',
                'type' => 'money',
            ];
        }

        $cols[] = ['key' => 'gross_revenue', 'label' => 'Doanh thu bán hàng (₫)', 'align' => 'right', 'type' => 'money'];
        $cols[] = ['key' => 'return_amount', 'label' => 'Giảm trừ / Trả hàng (₫)', 'align' => 'right', 'type' => 'money'];
        $cols[] = ['key' => 'net_revenue', 'label' => 'Doanh thu thuần (₫)', 'align' => 'right', 'type' => 'money'];
        $cols[] = ['key' => 'cashbook_settled', 'label' => 'Thực thu / hoàn quỹ (₫)', 'align' => 'right', 'type' => 'money'];

        return $cols;
    }

    public function rows(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $start = Carbon::instance($from);
        $end = Carbon::instance($to);

        $allGroups = Schema::hasTable('tax_industry_groups')
            ? TaxIndustryGroup::query()
                ->orderByDesc('is_default')
                ->orderBy('code')
                ->get()
                ->keyBy('id')
            : collect();

        $configuredGroups = $this->getConfiguredGroups();
        /** @var TaxIndustryGroup|null $defaultGroup */
        $defaultGroup = $allGroups
            ->where('is_default', true)
            ->sortByDesc(static fn (TaxIndustryGroup $g): int => $g->is_active ? 1 : 0)
            ->first();

        $entries = collect();

        // 1. Completed Sales + line tax group allocation + linked Cashbook receipt vouchers
        if (Schema::hasTable('sales')) {
            $sales = DB::table('sales as s')
                ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
                ->where('s.status', 'Completed')
                ->whereBetween('s.date', [$start, $end])
                ->select([
                    's.id',
                    's.reference',
                    's.date',
                    's.customer_name',
                    's.total_amount',
                    's.note',
                    'c.customer_name as master_customer_name',
                ])
                ->orderBy('s.date')
                ->orderBy('s.id')
                ->get();

            $saleIds = $sales->pluck('id')->map(static fn ($id) => (int) $id)->all();
            $saleLineAllocations = $this->allocateSalesByTaxGroup($saleIds, $sales->keyBy('id'), $allGroups, $defaultGroup);
            $saleCashVouchers = $this->loadCashVouchersForSales($saleIds);

            foreach ($sales as $sale) {
                $sid = (int) $sale->id;
                $saleDate = Carbon::parse($sale->date);
                $grossVnd = (int) round(((int) $sale->total_amount) / 100);
                $customerName = trim((string) ($sale->master_customer_name ?: $sale->customer_name ?: 'Khách lẻ'));

                $alloc = $saleLineAllocations[$sid] ?? [
                    'by_group' => [],
                    'labels' => ['Chưa phân nhóm'],
                ];
                $cvMeta = $saleCashVouchers[$sid] ?? ['codes' => [], 'settled_vnd' => 0];

                $row = [
                    '_sort_ts' => $saleDate->getTimestamp(),
                    '_sort_order' => 1,
                    '_sort_id' => $sid,
                    'entry_type' => 'sale',
                    'record_date' => $saleDate->format('d/m/Y'),
                    'voucher_code' => (string) $sale->reference,
                    'voucher_date' => $saleDate->format('d/m/Y H:i'),
                    'cash_voucher_code' => !empty($cvMeta['codes']) ? implode(', ', $cvMeta['codes']) : '—',
                    'description' => 'Bán hàng hóa, dịch vụ — ' . $customerName,
                    'tax_group_label' => implode('; ', $alloc['labels']),
                    'gross_revenue' => $grossVnd,
                    'return_amount' => 0,
                    'net_revenue' => $grossVnd,
                    'cashbook_settled' => (int) $cvMeta['settled_vnd'],
                ];

                foreach ($configuredGroups as $group) {
                    $row['tax_group_' . $group->id] = (int) ($alloc['by_group'][(int) $group->id] ?? 0);
                }

                $entries->push($row);
            }
        }

        // 2. Completed Sale Returns + line tax group allocation + linked Cashbook refund vouchers
        if (Schema::hasTable('sale_returns')) {
            $hasOrigSaleCol = Schema::hasColumn('sale_returns', 'sale_id');
            $retQuery = DB::table('sale_returns as sr')
                ->leftJoin('customers as c', 'c.id', '=', 'sr.customer_id')
                ->where('sr.status', 'Completed')
                ->whereBetween('sr.date', [$start, $end]);

            $selectCols = [
                'sr.id',
                'sr.reference',
                'sr.date',
                'sr.customer_name',
                'sr.total_amount',
                'sr.note',
                'c.customer_name as master_customer_name',
            ];

            if ($hasOrigSaleCol) {
                $retQuery->leftJoin('sales as orig_s', 'orig_s.id', '=', 'sr.sale_id');
                $selectCols[] = 'orig_s.reference as original_sale_reference';
            }

            $returns = $retQuery
                ->select($selectCols)
                ->orderBy('sr.date')
                ->orderBy('sr.id')
                ->get();

            $returnIds = $returns->pluck('id')->map(static fn ($id) => (int) $id)->all();
            $returnAllocations = $this->allocateReturnsByTaxGroup($returnIds, $returns->keyBy('id'), $allGroups, $defaultGroup);
            $returnCashVouchers = $this->loadCashVouchersForSaleReturns($returnIds);

            foreach ($returns as $ret) {
                $rid = (int) $ret->id;
                $retDate = Carbon::parse($ret->date);
                $returnVnd = (int) round(((int) $ret->total_amount) / 100);
                $customerName = trim((string) ($ret->master_customer_name ?: $ret->customer_name ?: 'Khách lẻ'));
                $origRef = !empty($ret->original_sale_reference) ? ' (đơn gốc ' . $ret->original_sale_reference . ')' : '';

                $alloc = $returnAllocations[$rid] ?? [
                    'by_group' => [],
                    'labels' => ['Chưa phân nhóm'],
                ];
                $cvMeta = $returnCashVouchers[$rid] ?? ['codes' => [], 'settled_vnd' => 0];

                $row = [
                    '_sort_ts' => $retDate->getTimestamp(),
                    '_sort_order' => 2,
                    '_sort_id' => $rid,
                    'entry_type' => 'sale_return',
                    'record_date' => $retDate->format('d/m/Y'),
                    'voucher_code' => (string) $ret->reference,
                    'voucher_date' => $retDate->format('d/m/Y H:i'),
                    'cash_voucher_code' => !empty($cvMeta['codes']) ? implode(', ', $cvMeta['codes']) : '—',
                    'description' => 'Hàng bán bị trả lại' . $origRef . ' — ' . $customerName,
                    'tax_group_label' => implode('; ', $alloc['labels']),
                    'gross_revenue' => 0,
                    'return_amount' => $returnVnd,
                    'net_revenue' => -$returnVnd,
                    'cashbook_settled' => -((int) $cvMeta['settled_vnd']),
                ];

                foreach ($configuredGroups as $group) {
                    $gAmt = (int) ($alloc['by_group'][(int) $group->id] ?? 0);
                    $row['tax_group_' . $group->id] = $gAmt > 0 ? -$gAmt : 0;
                }

                $entries->push($row);
            }
        }

        return $entries
            ->sort(static function (array $a, array $b): int {
                if ($a['_sort_ts'] !== $b['_sort_ts']) {
                    return $a['_sort_ts'] <=> $b['_sort_ts'];
                }
                if ($a['_sort_order'] !== $b['_sort_order']) {
                    return $a['_sort_order'] <=> $b['_sort_order'];
                }

                return $a['_sort_id'] <=> $b['_sort_id'];
            })
            ->values();
    }

    public function totals(Collection $rows): array
    {
        $totals = [
            'record_date' => '',
            'voucher_code' => 'TỔNG CỘNG (' . $rows->count() . ' chứng từ)',
            'voucher_date' => '',
            'cash_voucher_code' => '',
            'description' => '',
            'tax_group_label' => '',
        ];

        foreach ($this->getConfiguredGroups() as $group) {
            $colKey = 'tax_group_' . $group->id;
            $totals[$colKey] = (int) $rows->sum($colKey);
        }

        $gross = (int) $rows->sum('gross_revenue');
        $returns = (int) $rows->sum('return_amount');

        $totals['gross_revenue'] = $gross;
        $totals['return_amount'] = $returns;
        $totals['net_revenue'] = $gross - $returns;
        $totals['cashbook_settled'] = (int) $rows->sum('cashbook_settled');

        return $totals;
    }

    /**
     * @return Collection<int, TaxIndustryGroup>
     */
    private function getConfiguredGroups(): Collection
    {
        if ($this->cachedActiveGroups !== null) {
            return $this->cachedActiveGroups;
        }

        if (!Schema::hasTable('tax_industry_groups')) {
            $this->cachedActiveGroups = collect();

            return $this->cachedActiveGroups;
        }

        $this->cachedActiveGroups = TaxIndustryGroup::query()
            ->where(function ($q) {
                $q->where('is_active', true)
                    ->orWhere('is_default', true);
            })
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();

        return $this->cachedActiveGroups;
    }

    /**
     * @param array<int, int> $saleIds
     * @param Collection<int, object> $salesById
     * @param Collection<int, TaxIndustryGroup> $allGroups
     * @return array<int, array{by_group: array<int, int>, labels: array<int, string>}>
     */
    private function allocateSalesByTaxGroup(
        array $saleIds,
        Collection $salesById,
        Collection $allGroups,
        ?TaxIndustryGroup $defaultGroup
    ): array {
        if (empty($saleIds)) {
            return [];
        }

        $linesBySale = collect();
        $hasProdTaxCol = Schema::hasColumn('products', 'tax_industry_group_id');
        $hasCatTaxCol = Schema::hasColumn('categories', 'tax_industry_group_id');

        if (Schema::hasTable('sale_details')) {
            $selectCols = [
                'sd.id',
                'sd.sale_id',
                'sd.sub_total',
            ];
            if ($hasProdTaxCol) {
                $selectCols[] = 'p.tax_industry_group_id as product_tax_group_id';
            }
            if ($hasCatTaxCol) {
                $selectCols[] = 'c.tax_industry_group_id as category_tax_group_id';
            }

            $linesBySale = DB::table('sale_details as sd')
                ->leftJoin('products as p', 'p.id', '=', 'sd.product_id')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->whereIn('sd.sale_id', $saleIds)
                ->orderBy('sd.sale_id')
                ->orderBy('sd.id')
                ->get($selectCols)
                ->groupBy('sale_id');
        }

        $result = [];
        foreach ($saleIds as $sid) {
            $saleObj = $salesById->get($sid);
            $saleTotalVnd = $saleObj ? max(0, (int) round(((int) $saleObj->total_amount) / 100)) : 0;
            $saleLines = $linesBySale->get($sid, collect());

            $byGroup = [];
            $labels = [];

            if ($saleLines->isEmpty()) {
                $gid = $defaultGroup ? (int) $defaultGroup->id : 0;
                $byGroup[$gid] = $saleTotalVnd;
                $labels[$gid] = $defaultGroup ? $defaultGroup->name : 'Chưa phân nhóm';
            } else {
                $linesSumVnd = 0;
                $lastPositiveId = null;
                foreach ($saleLines as $line) {
                    $lineSub = max(0, (int) round(((int) $line->sub_total) / 100));
                    $linesSumVnd += $lineSub;
                    if ($lineSub > 0) {
                        $lastPositiveId = (int) $line->id;
                    }
                }

                $allocatedSoFar = 0;
                foreach ($saleLines as $idx => $line) {
                    $lid = (int) $line->id;
                    $lineSub = max(0, (int) round(((int) $line->sub_total) / 100));

                    if ($saleTotalVnd <= 0) {
                        $allocVnd = 0;
                    } elseif ($linesSumVnd <= 0) {
                        $allocVnd = $idx === 0 ? $saleTotalVnd : 0;
                    } elseif ($lid === $lastPositiveId) {
                        $allocVnd = max(0, $saleTotalVnd - $allocatedSoFar);
                    } elseif ($lineSub <= 0) {
                        $allocVnd = 0;
                    } else {
                        $allocVnd = max(0, (int) round($saleTotalVnd * $lineSub / $linesSumVnd));
                        $allocatedSoFar += $allocVnd;
                    }

                    $prodGid = $hasProdTaxCol && !empty($line->product_tax_group_id) ? (int) $line->product_tax_group_id : null;
                    $catGid = $hasCatTaxCol && !empty($line->category_tax_group_id) ? (int) $line->category_tax_group_id : null;

                    $gid = ($prodGid && $allGroups->has($prodGid))
                        ? $prodGid
                        : (($catGid && $allGroups->has($catGid))
                            ? $catGid
                            : ($defaultGroup ? (int) $defaultGroup->id : 0));

                    $byGroup[$gid] = ($byGroup[$gid] ?? 0) + $allocVnd;
                    $labels[$gid] = $gid > 0 && $allGroups->has($gid)
                        ? (string) $allGroups->get($gid)->name
                        : 'Chưa phân nhóm';
                }
            }

            $result[$sid] = [
                'by_group' => $byGroup,
                'labels' => array_values($labels),
            ];
        }

        return $result;
    }

    /**
     * @param array<int, int> $returnIds
     * @param Collection<int, object> $returnsById
     * @param Collection<int, TaxIndustryGroup> $allGroups
     * @return array<int, array{by_group: array<int, int>, labels: array<int, string>}>
     */
    private function allocateReturnsByTaxGroup(
        array $returnIds,
        Collection $returnsById,
        Collection $allGroups,
        ?TaxIndustryGroup $defaultGroup
    ): array {
        if (empty($returnIds)) {
            return [];
        }

        $linesByReturn = collect();
        $hasProdTaxCol = Schema::hasColumn('products', 'tax_industry_group_id');
        $hasCatTaxCol = Schema::hasColumn('categories', 'tax_industry_group_id');

        if (Schema::hasTable('sale_return_details')) {
            $selectCols = [
                'srd.id',
                'srd.sale_return_id',
                'srd.sub_total',
            ];
            if ($hasProdTaxCol) {
                $selectCols[] = 'p.tax_industry_group_id as product_tax_group_id';
            }
            if ($hasCatTaxCol) {
                $selectCols[] = 'c.tax_industry_group_id as category_tax_group_id';
            }

            $linesByReturn = DB::table('sale_return_details as srd')
                ->leftJoin('products as p', 'p.id', '=', 'srd.product_id')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->whereIn('srd.sale_return_id', $returnIds)
                ->orderBy('srd.sale_return_id')
                ->orderBy('srd.id')
                ->get($selectCols)
                ->groupBy('sale_return_id');
        }

        $result = [];
        foreach ($returnIds as $rid) {
            $retObj = $returnsById->get($rid);
            $returnTotalVnd = $retObj ? max(0, (int) round(((int) $retObj->total_amount) / 100)) : 0;
            $retLines = $linesByReturn->get($rid, collect());

            $byGroup = [];
            $labels = [];

            if ($retLines->isEmpty()) {
                $gid = $defaultGroup ? (int) $defaultGroup->id : 0;
                $byGroup[$gid] = $returnTotalVnd;
                $labels[$gid] = $defaultGroup ? $defaultGroup->name : 'Chưa phân nhóm';
            } else {
                $linesSumVnd = 0;
                $lastPositiveId = null;
                foreach ($retLines as $line) {
                    $lineSub = max(0, (int) round(((int) $line->sub_total) / 100));
                    $linesSumVnd += $lineSub;
                    if ($lineSub > 0) {
                        $lastPositiveId = (int) $line->id;
                    }
                }

                $allocatedSoFar = 0;
                foreach ($retLines as $idx => $line) {
                    $lid = (int) $line->id;
                    $lineSub = max(0, (int) round(((int) $line->sub_total) / 100));

                    if ($returnTotalVnd <= 0) {
                        $allocVnd = 0;
                    } elseif ($linesSumVnd <= 0) {
                        $allocVnd = $idx === 0 ? $returnTotalVnd : 0;
                    } elseif ($lid === $lastPositiveId) {
                        $allocVnd = max(0, $returnTotalVnd - $allocatedSoFar);
                    } elseif ($lineSub <= 0) {
                        $allocVnd = 0;
                    } else {
                        $allocVnd = max(0, (int) round($returnTotalVnd * $lineSub / $linesSumVnd));
                        $allocatedSoFar += $allocVnd;
                    }

                    $prodGid = $hasProdTaxCol && !empty($line->product_tax_group_id) ? (int) $line->product_tax_group_id : null;
                    $catGid = $hasCatTaxCol && !empty($line->category_tax_group_id) ? (int) $line->category_tax_group_id : null;

                    $gid = ($prodGid && $allGroups->has($prodGid))
                        ? $prodGid
                        : (($catGid && $allGroups->has($catGid))
                            ? $catGid
                            : ($defaultGroup ? (int) $defaultGroup->id : 0));

                    $byGroup[$gid] = ($byGroup[$gid] ?? 0) + $allocVnd;
                    $labels[$gid] = $gid > 0 && $allGroups->has($gid)
                        ? (string) $allGroups->get($gid)->name
                        : 'Chưa phân nhóm';
                }
            }

            $result[$rid] = [
                'by_group' => $byGroup,
                'labels' => array_values($labels),
            ];
        }

        return $result;
    }

    /**
     * Load non-voided Cashbook receipt vouchers linked to SalePayment / Sale rows.
     *
     * @param array<int, int> $saleIds
     * @return array<int, array{codes: array<int, string>, settled_vnd: int}>
     */
    private function loadCashVouchersForSales(array $saleIds): array
    {
        if (empty($saleIds) || !Schema::hasTable('cash_vouchers')) {
            return [];
        }

        $result = [];
        $saleMorph = (new Sale())->getMorphClass();
        $salePaymentMorph = (new SalePayment())->getMorphClass();

        if (Schema::hasTable('sale_payments')) {
            $spVouchers = DB::table('cash_vouchers as cv')
                ->join('sale_payments as sp', function ($join) use ($salePaymentMorph) {
                    $join->on('sp.id', '=', 'cv.reference_id')
                        ->where('cv.reference_type', '=', $salePaymentMorph);
                })
                ->whereNull('cv.deleted_at')
                ->whereNull('cv.transfer_pair_id')
                ->where('cv.kind', CashVoucher::KIND_RECEIPT)
                ->whereIn('sp.sale_id', $saleIds)
                ->orderBy('cv.id')
                ->get(['sp.sale_id', 'cv.code', 'cv.amount']);

            foreach ($spVouchers as $v) {
                $sid = (int) $v->sale_id;
                $result[$sid]['codes'][] = (string) $v->code;
                $result[$sid]['settled_vnd'] = ($result[$sid]['settled_vnd'] ?? 0) + (int) round(((int) $v->amount) / 100);
            }
        }

        $directVouchers = DB::table('cash_vouchers as cv')
            ->whereNull('cv.deleted_at')
            ->whereNull('cv.transfer_pair_id')
            ->where('cv.kind', CashVoucher::KIND_RECEIPT)
            ->where('cv.reference_type', $saleMorph)
            ->whereIn('cv.reference_id', $saleIds)
            ->orderBy('cv.id')
            ->get(['cv.reference_id as sale_id', 'cv.code', 'cv.amount']);

        foreach ($directVouchers as $v) {
            $sid = (int) $v->sale_id;
            $result[$sid]['codes'][] = (string) $v->code;
            $result[$sid]['settled_vnd'] = ($result[$sid]['settled_vnd'] ?? 0) + (int) round(((int) $v->amount) / 100);
        }

        foreach ($result as $sid => $meta) {
            $result[$sid]['codes'] = array_values(array_unique($meta['codes'] ?? []));
        }

        return $result;
    }

    /**
     * Load non-voided Cashbook payment vouchers linked to SaleReturnPayment / SaleReturn rows.
     *
     * @param array<int, int> $returnIds
     * @return array<int, array{codes: array<int, string>, settled_vnd: int}>
     */
    private function loadCashVouchersForSaleReturns(array $returnIds): array
    {
        if (empty($returnIds) || !Schema::hasTable('cash_vouchers')) {
            return [];
        }

        $result = [];
        $returnMorph = (new SaleReturn())->getMorphClass();
        $returnPaymentMorph = (new SaleReturnPayment())->getMorphClass();

        if (Schema::hasTable('sale_return_payments')) {
            $srpVouchers = DB::table('cash_vouchers as cv')
                ->join('sale_return_payments as srp', function ($join) use ($returnPaymentMorph) {
                    $join->on('srp.id', '=', 'cv.reference_id')
                        ->where('cv.reference_type', '=', $returnPaymentMorph);
                })
                ->whereNull('cv.deleted_at')
                ->whereNull('cv.transfer_pair_id')
                ->where('cv.kind', CashVoucher::KIND_PAYMENT)
                ->whereIn('srp.sale_return_id', $returnIds)
                ->orderBy('cv.id')
                ->get(['srp.sale_return_id', 'cv.code', 'cv.amount']);

            foreach ($srpVouchers as $v) {
                $rid = (int) $v->sale_return_id;
                $result[$rid]['codes'][] = (string) $v->code;
                $result[$rid]['settled_vnd'] = ($result[$rid]['settled_vnd'] ?? 0) + (int) round(((int) $v->amount) / 100);
            }
        }

        $directVouchers = DB::table('cash_vouchers as cv')
            ->whereNull('cv.deleted_at')
            ->whereNull('cv.transfer_pair_id')
            ->where('cv.kind', CashVoucher::KIND_PAYMENT)
            ->where('cv.reference_type', $returnMorph)
            ->whereIn('cv.reference_id', $returnIds)
            ->orderBy('cv.id')
            ->get(['cv.reference_id as sale_return_id', 'cv.code', 'cv.amount']);

        foreach ($directVouchers as $v) {
            $rid = (int) $v->sale_return_id;
            $result[$rid]['codes'][] = (string) $v->code;
            $result[$rid]['settled_vnd'] = ($result[$rid]['settled_vnd'] ?? 0) + (int) round(((int) $v->amount) / 100);
        }

        foreach ($result as $rid => $meta) {
            $result[$rid]['codes'] = array_values(array_unique($meta['codes'] ?? []));
        }

        return $result;
    }
}
