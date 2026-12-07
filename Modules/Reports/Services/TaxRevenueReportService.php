<?php

namespace Modules\Reports\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\TaxIndustryGroup;

class TaxRevenueReportService
{
    public const DISCLAIMER = 'Số liệu ước tính tham khảo theo cấu hình của cửa hàng';

    /**
     * Generate net revenue & estimated tax reference report grouped by Tax Industry Group and Month/Quarter.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function generate(array $filters = []): array
    {
        $now = now();
        $year = isset($filters['year']) && is_numeric($filters['year'])
            ? max(2000, min(2100, (int) $filters['year']))
            : (int) $now->format('Y');

        $periodType = isset($filters['period_type']) && $filters['period_type'] === 'month'
            ? 'month'
            : 'quarter';

        $period = null;
        if (isset($filters['period']) && $filters['period'] !== '' && $filters['period'] !== null && is_numeric($filters['period'])) {
            $rawPeriod = (int) $filters['period'];
            if ($periodType === 'month' && $rawPeriod >= 1 && $rawPeriod <= 12) {
                $period = $rawPeriod;
            } elseif ($periodType === 'quarter' && $rawPeriod >= 1 && $rawPeriod <= 4) {
                $period = $rawPeriod;
            }
        }

        [$start, $end] = $this->resolvePeriodBounds($year, $periodType, $period);

        $allGroups = Schema::hasTable('tax_industry_groups')
            ? TaxIndustryGroup::query()
                ->orderByDesc('is_default')
                ->orderBy('code')
                ->get()
                ->keyBy('id')
            : collect();

        /** @var TaxIndustryGroup|null $defaultGroup */
        $defaultGroup = $allGroups
            ->where('is_default', true)
            ->sortByDesc(static fn (TaxIndustryGroup $g): int => $g->is_active ? 1 : 0)
            ->first();

        $allocatedSales = $this->collectAllocatedSaleLinesWithTaxGroup($start, $end, $allGroups, $defaultGroup);
        $allocatedReturns = $this->collectAllocatedReturnLinesWithTaxGroup($start, $end, $allGroups, $defaultGroup);

        // Determine active/referenced group descriptors
        $groupCatalog = [];
        foreach ($allGroups as $gid => $gModel) {
            if ($gModel->is_active || $gModel->is_default) {
                $groupCatalog[(int) $gid] = $this->describeGroup($gModel);
            }
        }

        foreach ($allocatedSales as $sLine) {
            $gid = (int) $sLine['group_key'];
            if (!isset($groupCatalog[$gid])) {
                $groupCatalog[$gid] = $gid > 0 && $allGroups->has($gid)
                    ? $this->describeGroup($allGroups->get($gid))
                    : $this->describeUngrouped();
            }
        }
        foreach ($allocatedReturns as $rLine) {
            $gid = (int) $rLine['group_key'];
            if (!isset($groupCatalog[$gid])) {
                $groupCatalog[$gid] = $gid > 0 && $allGroups->has($gid)
                    ? $this->describeGroup($allGroups->get($gid))
                    : $this->describeUngrouped();
            }
        }

        // Build Group Summary across selected bounds
        $salesByGroup = $allocatedSales->groupBy('group_key');
        $returnsByGroup = $allocatedReturns->groupBy('group_key');

        $groupsSummary = [];
        $totals = [
            'orders_count' => $allocatedSales->pluck('sale_id')->unique()->count(),
            'gross_revenue' => 0,
            'discount_amount' => 0,
            'return_amount' => 0,
            'net_revenue' => 0,
            'estimated_vat' => 0,
            'estimated_pit' => 0,
            'estimated_total_tax' => 0,
        ];

        foreach ($groupCatalog as $gid => $gMeta) {
            $gSales = $salesByGroup->get($gid, collect());
            $gReturns = $returnsByGroup->get($gid, collect());

            $grossVnd = (int) $gSales->sum('net_sale_line_vnd');
            $discVnd = (int) $gSales->sum('discount_vnd');
            $returnVnd = (int) $gReturns->sum('return_line_vnd');
            $netVnd = $grossVnd - $returnVnd;
            $ordersCount = $gSales->pluck('sale_id')->unique()->count();

            $taxBase = max(0, $netVnd);
            $estVat = (int) round($taxBase * $gMeta['vat_rate'] / 100);
            $estPit = (int) round($taxBase * $gMeta['pit_rate'] / 100);
            $estTotalTax = $estVat + $estPit;

            $groupsSummary[] = [
                'group_id' => $gMeta['group_id'],
                'group_code' => $gMeta['group_code'],
                'group_name' => $gMeta['group_name'],
                'vat_rate' => $gMeta['vat_rate'],
                'pit_rate' => $gMeta['pit_rate'],
                'orders_count' => $ordersCount,
                'gross_revenue' => $grossVnd,
                'discount_amount' => $discVnd,
                'return_amount' => $returnVnd,
                'net_revenue' => $netVnd,
                'estimated_vat' => $estVat,
                'estimated_pit' => $estPit,
                'estimated_total_tax' => $estTotalTax,
            ];

            $totals['gross_revenue'] += $grossVnd;
            $totals['discount_amount'] += $discVnd;
            $totals['return_amount'] += $returnVnd;
            $totals['net_revenue'] += $netVnd;
            $totals['estimated_vat'] += $estVat;
            $totals['estimated_pit'] += $estPit;
            $totals['estimated_total_tax'] += $estTotalTax;
        }

        // Build Month (1..12) or Quarter (1..4) breakdown
        $periodIndices = $period !== null
            ? [$period]
            : ($periodType === 'month' ? range(1, 12) : range(1, 4));

        $periodRows = [];
        $flatPeriodGroupRows = [];

        foreach ($periodIndices as $pIdx) {
            $pLabel = $periodType === 'month'
                ? sprintf('Tháng %02d/%d', $pIdx, $year)
                : sprintf('Quý %d/%d', $pIdx, $year);

            $pSales = $allocatedSales->where($periodType, $pIdx);
            $pReturns = $allocatedReturns->where($periodType, $pIdx);

            $pSalesByGroup = $pSales->groupBy('group_key');
            $pReturnsByGroup = $pReturns->groupBy('group_key');

            $pGroupItems = [];
            $pSubtotal = [
                'orders_count' => $pSales->pluck('sale_id')->unique()->count(),
                'gross_revenue' => 0,
                'return_amount' => 0,
                'net_revenue' => 0,
                'estimated_vat' => 0,
                'estimated_pit' => 0,
                'estimated_total_tax' => 0,
            ];

            foreach ($groupCatalog as $gid => $gMeta) {
                $gs = $pSalesByGroup->get($gid, collect());
                $gr = $pReturnsByGroup->get($gid, collect());

                $grossVnd = (int) $gs->sum('net_sale_line_vnd');
                $returnVnd = (int) $gr->sum('return_line_vnd');
                $netVnd = $grossVnd - $returnVnd;
                $ordersCnt = $gs->pluck('sale_id')->unique()->count();

                if ($grossVnd === 0 && $returnVnd === 0 && $ordersCnt === 0) {
                    continue;
                }

                $taxBase = max(0, $netVnd);
                $estVat = (int) round($taxBase * $gMeta['vat_rate'] / 100);
                $estPit = (int) round($taxBase * $gMeta['pit_rate'] / 100);
                $estTotal = $estVat + $estPit;

                $item = [
                    'period_index' => $pIdx,
                    'period_label' => $pLabel,
                    'group_id' => $gMeta['group_id'],
                    'group_code' => $gMeta['group_code'],
                    'group_name' => $gMeta['group_name'],
                    'vat_rate' => $gMeta['vat_rate'],
                    'pit_rate' => $gMeta['pit_rate'],
                    'orders_count' => $ordersCnt,
                    'gross_revenue' => $grossVnd,
                    'return_amount' => $returnVnd,
                    'net_revenue' => $netVnd,
                    'estimated_vat' => $estVat,
                    'estimated_pit' => $estPit,
                    'estimated_total_tax' => $estTotal,
                ];

                $pGroupItems[] = $item;
                $flatPeriodGroupRows[] = $item;

                $pSubtotal['gross_revenue'] += $grossVnd;
                $pSubtotal['return_amount'] += $returnVnd;
                $pSubtotal['net_revenue'] += $netVnd;
                $pSubtotal['estimated_vat'] += $estVat;
                $pSubtotal['estimated_pit'] += $estPit;
                $pSubtotal['estimated_total_tax'] += $estTotal;
            }

            $periodRows[] = [
                'period_index' => $pIdx,
                'period_label' => $pLabel,
                'groups' => $pGroupItems,
                'subtotal' => $pSubtotal,
            ];
        }

        $setting = Schema::hasTable('settings') ? Setting::without(['currency'])->first() : null;

        return [
            'disclaimer' => self::DISCLAIMER,
            'filters' => [
                'year' => $year,
                'period_type' => $periodType,
                'period' => $period,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
            ],
            'tax_profile' => [
                'company_name' => $setting?->company_name ?? '',
                'tax_code' => $setting?->tax_code ?? null,
                'business_type' => $setting?->business_type ?? null,
                'business_type_label' => $setting && $setting->business_type
                    ? (Setting::BUSINESS_TYPES[$setting->business_type] ?? $setting->business_type)
                    : null,
                'tax_method' => $setting?->tax_method ?? null,
                'tax_method_label' => $setting && $setting->tax_method
                    ? (Setting::TAX_METHODS[$setting->tax_method] ?? $setting->tax_method)
                    : null,
                'primary_industry' => $setting?->primary_industry ?? null,
            ],
            'groups_summary' => $groupsSummary,
            'period_rows' => $periodRows,
            'flat_period_group_rows' => $flatPeriodGroupRows,
            'totals' => $totals,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolvePeriodBounds(int $year, string $periodType, ?int $period): array
    {
        if ($period !== null) {
            if ($periodType === 'month') {
                $start = Carbon::create($year, $period, 1, 0, 0, 0)->startOfMonth()->startOfDay();
                $end = $start->copy()->endOfMonth()->endOfDay();

                return [$start, $end];
            }

            $startMonth = (($period - 1) * 3) + 1;
            $start = Carbon::create($year, $startMonth, 1, 0, 0, 0)->startOfMonth()->startOfDay();
            $end = $start->copy()->addMonths(2)->endOfMonth()->endOfDay();

            return [$start, $end];
        }

        return [
            Carbon::create($year, 1, 1, 0, 0, 0)->startOfYear()->startOfDay(),
            Carbon::create($year, 12, 31, 23, 59, 59)->endOfYear()->endOfDay(),
        ];
    }

    /**
     * @param Collection<int, TaxIndustryGroup> $allGroups
     * @return Collection<int, array<string, mixed>>
     */
    private function collectAllocatedSaleLinesWithTaxGroup(
        Carbon $start,
        Carbon $end,
        Collection $allGroups,
        ?TaxIndustryGroup $defaultGroup
    ): Collection {
        if (!Schema::hasTable('sale_details') || !Schema::hasTable('sales')) {
            return collect();
        }

        $hasProdTaxCol = Schema::hasColumn('products', 'tax_industry_group_id');
        $hasCatTaxCol = Schema::hasColumn('categories', 'tax_industry_group_id');

        $selectCols = [
            'sd.id',
            'sd.sale_id',
            'sd.product_id',
            'sd.sub_total',
            's.date as sale_date',
            's.total_amount as sale_total_cents',
            'p.category_id',
        ];
        if ($hasProdTaxCol) {
            $selectCols[] = 'p.tax_industry_group_id as product_tax_group_id';
        }
        if ($hasCatTaxCol) {
            $selectCols[] = 'c.tax_industry_group_id as category_tax_group_id';
        }

        $rawLines = DB::table('sale_details as sd')
            ->join('sales as s', 's.id', '=', 'sd.sale_id')
            ->leftJoin('products as p', 'p.id', '=', 'sd.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('s.status', 'Completed')
            ->whereBetween('s.date', [$start, $end])
            ->orderBy('sd.sale_id')
            ->orderBy('sd.id')
            ->get($selectCols)
            ->groupBy('sale_id');

        $allocated = collect();

        foreach ($rawLines as $saleId => $saleLines) {
            $itemsSubtotalVnd = 0;
            $lastPositiveId = null;

            foreach ($saleLines as $line) {
                $lineSubVnd = max(0, (int) round(((int) $line->sub_total) / 100));
                $itemsSubtotalVnd += $lineSubVnd;
                if ($lineSubVnd > 0) {
                    $lastPositiveId = (int) $line->id;
                }
            }

            $first = $saleLines->first();
            $saleTotalVnd = max(0, (int) round(((int) $first->sale_total_cents) / 100));
            $effectiveOrderDiscVnd = max(0, $itemsSubtotalVnd - $saleTotalVnd);
            $allocatedDiscSoFar = 0;

            $saleDate = Carbon::parse($first->sale_date);
            $month = (int) $saleDate->format('n');
            $quarter = intdiv($month - 1, 3) + 1;

            foreach ($saleLines as $line) {
                $lid = (int) $line->id;
                $lineSubVnd = max(0, (int) round(((int) $line->sub_total) / 100));

                if ($itemsSubtotalVnd <= 0 || $lineSubVnd <= 0 || $effectiveOrderDiscVnd <= 0) {
                    $allocDisc = 0;
                } elseif ($lid === $lastPositiveId) {
                    $allocDisc = max(0, $effectiveOrderDiscVnd - $allocatedDiscSoFar);
                } else {
                    $allocDisc = min($lineSubVnd, max(0, (int) round($effectiveOrderDiscVnd * $lineSubVnd / $itemsSubtotalVnd)));
                    $allocatedDiscSoFar += $allocDisc;
                }

                $prodGroupId = $hasProdTaxCol && !empty($line->product_tax_group_id)
                    ? (int) $line->product_tax_group_id
                    : null;
                $catGroupId = $hasCatTaxCol && !empty($line->category_tax_group_id)
                    ? (int) $line->category_tax_group_id
                    : null;

                $resolvedGroupId = $this->resolveGroupId($prodGroupId, $catGroupId, $allGroups, $defaultGroup);

                $allocated->push([
                    'sale_id' => (int) $saleId,
                    'month' => $month,
                    'quarter' => $quarter,
                    'group_key' => $resolvedGroupId,
                    'discount_vnd' => $allocDisc,
                    'net_sale_line_vnd' => max(0, $lineSubVnd - $allocDisc),
                ]);
            }
        }

        return $allocated;
    }

    /**
     * @param Collection<int, TaxIndustryGroup> $allGroups
     * @return Collection<int, array<string, mixed>>
     */
    private function collectAllocatedReturnLinesWithTaxGroup(
        Carbon $start,
        Carbon $end,
        Collection $allGroups,
        ?TaxIndustryGroup $defaultGroup
    ): Collection {
        if (!Schema::hasTable('sale_return_details') || !Schema::hasTable('sale_returns')) {
            return collect();
        }

        $hasProdTaxCol = Schema::hasColumn('products', 'tax_industry_group_id');
        $hasCatTaxCol = Schema::hasColumn('categories', 'tax_industry_group_id');

        $selectCols = [
            'srd.id',
            'srd.sale_return_id',
            'srd.product_id',
            'srd.sub_total',
            'sr.date as return_date',
            'sr.total_amount as return_total_cents',
            'p.category_id',
        ];
        if ($hasProdTaxCol) {
            $selectCols[] = 'p.tax_industry_group_id as product_tax_group_id';
        }
        if ($hasCatTaxCol) {
            $selectCols[] = 'c.tax_industry_group_id as category_tax_group_id';
        }

        $rawReturns = DB::table('sale_return_details as srd')
            ->join('sale_returns as sr', 'sr.id', '=', 'srd.sale_return_id')
            ->leftJoin('products as p', 'p.id', '=', 'srd.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('sr.status', 'Completed')
            ->whereBetween('sr.date', [$start, $end])
            ->orderBy('srd.sale_return_id')
            ->orderBy('srd.id')
            ->get($selectCols)
            ->groupBy('sale_return_id');

        $allocated = collect();

        foreach ($rawReturns as $returnId => $retLines) {
            $linesSumVnd = 0;
            $lastPositiveId = null;

            foreach ($retLines as $line) {
                $lineSubVnd = max(0, (int) round(((int) $line->sub_total) / 100));
                $linesSumVnd += $lineSubVnd;
                if ($lineSubVnd > 0) {
                    $lastPositiveId = (int) $line->id;
                }
            }

            $first = $retLines->first();
            $returnTotalVnd = max(0, (int) round(((int) $first->return_total_cents) / 100));
            $allocatedSoFar = 0;

            $retDate = Carbon::parse($first->return_date);
            $month = (int) $retDate->format('n');
            $quarter = intdiv($month - 1, 3) + 1;

            foreach ($retLines as $line) {
                $lid = (int) $line->id;
                $lineSubVnd = max(0, (int) round(((int) $line->sub_total) / 100));

                if ($linesSumVnd <= 0 || $lineSubVnd <= 0 || $returnTotalVnd <= 0) {
                    $allocVnd = 0;
                } elseif ($linesSumVnd === $returnTotalVnd) {
                    $allocVnd = $lineSubVnd;
                } elseif ($lid === $lastPositiveId) {
                    $allocVnd = max(0, $returnTotalVnd - $allocatedSoFar);
                } else {
                    $allocVnd = max(0, (int) round($returnTotalVnd * $lineSubVnd / $linesSumVnd));
                    $allocatedSoFar += $allocVnd;
                }

                $prodGroupId = $hasProdTaxCol && !empty($line->product_tax_group_id)
                    ? (int) $line->product_tax_group_id
                    : null;
                $catGroupId = $hasCatTaxCol && !empty($line->category_tax_group_id)
                    ? (int) $line->category_tax_group_id
                    : null;

                $resolvedGroupId = $this->resolveGroupId($prodGroupId, $catGroupId, $allGroups, $defaultGroup);

                $allocated->push([
                    'sale_return_id' => (int) $returnId,
                    'month' => $month,
                    'quarter' => $quarter,
                    'group_key' => $resolvedGroupId,
                    'return_line_vnd' => $allocVnd,
                ]);
            }
        }

        return $allocated;
    }

    /**
     * @param Collection<int, TaxIndustryGroup> $allGroups
     */
    private function resolveGroupId(
        ?int $productGroupId,
        ?int $categoryGroupId,
        Collection $allGroups,
        ?TaxIndustryGroup $defaultGroup
    ): int {
        if ($productGroupId !== null && $allGroups->has($productGroupId)) {
            return $productGroupId;
        }

        if ($categoryGroupId !== null && $allGroups->has($categoryGroupId)) {
            return $categoryGroupId;
        }

        if ($defaultGroup !== null) {
            return (int) $defaultGroup->id;
        }

        return 0;
    }

    /**
     * @return array{group_id: int|null, group_code: string, group_name: string, vat_rate: float, pit_rate: float}
     */
    private function describeGroup(TaxIndustryGroup $group): array
    {
        return [
            'group_id' => (int) $group->id,
            'group_code' => (string) $group->code,
            'group_name' => (string) $group->name,
            'vat_rate' => round((float) $group->vat_rate, 2),
            'pit_rate' => round((float) $group->pit_rate, 2),
        ];
    }

    /**
     * @return array{group_id: null, group_code: string, group_name: string, vat_rate: float, pit_rate: float}
     */
    private function describeUngrouped(): array
    {
        return [
            'group_id' => null,
            'group_code' => 'CHUA_PHAN_NHOM',
            'group_name' => 'Chưa phân nhóm ngành thuế',
            'vat_rate' => 0.0,
            'pit_rate' => 0.0,
        ];
    }
}
