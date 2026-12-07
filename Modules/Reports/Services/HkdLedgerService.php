<?php

namespace Modules\Reports\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Reports\Contracts\LedgerTemplate;
use Modules\Reports\Ledgers\ConfigurableCashbookLedger;
use Modules\Reports\Ledgers\ConfigurableSalesRevenueLedger;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\TaxIndustryGroup;

class HkdLedgerService
{
    public const XML_ETAX_UNSUPPORTED_REASON = 'Hệ thống không tự sinh tệp XML eTax khi chưa có lược đồ XSD chính thức tương ứng với mẫu tờ khai được kế toán xác nhận. Vui lòng xuất bảng tổng hợp Excel (.xlsx) hoặc JSON để đối chiếu kê khai.';

    public function __construct(
        private readonly ReportService $reportService
    ) {
    }

    /**
     * Registry of available LedgerTemplate implementations.
     *
     * @return array<string, LedgerTemplate>
     */
    public function availableTemplates(): array
    {
        $templates = [
            new ConfigurableSalesRevenueLedger(),
            new ConfigurableCashbookLedger(),
        ];

        $map = [];
        foreach ($templates as $tpl) {
            $map[$tpl->key()] = $tpl;
        }

        return $map;
    }

    public function resolveTemplate(?string $key = null): LedgerTemplate
    {
        $available = $this->availableTemplates();
        $cleanKey = $key !== null ? trim($key) : '';

        if ($cleanKey !== '' && isset($available[$cleanKey])) {
            return $available[$cleanKey];
        }

        return $available[ConfigurableSalesRevenueLedger::KEY];
    }

    /**
     * Build preview / export payload for a selected LedgerTemplate and date range.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function buildLedgerPayload(array $filters = []): array
    {
        $range = $this->reportService->resolveDateRange(
            isset($filters['start_date']) ? (string) $filters['start_date'] : null,
            isset($filters['end_date']) ? (string) $filters['end_date'] : null
        );

        $template = $this->resolveTemplate(isset($filters['template']) ? (string) $filters['template'] : null);
        $columns = $template->columns();
        $rows = $template->rows($range['start'], $range['end']);
        $totals = $template->totals($rows);
        $setting = Schema::hasTable('settings') ? Setting::without(['currency'])->first() : null;

        return [
            'template' => $template,
            'template_key' => $template->key(),
            'title' => $template->title(),
            'disclaimer' => $template->disclaimer(),
            'xml_etax_note' => self::XML_ETAX_UNSUPPORTED_REASON,
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'filters' => [
                'template' => $template->key(),
                'start_date' => $range['start_date'],
                'end_date' => $range['end_date'],
                'start' => $range['start'],
                'end' => $range['end'],
            ],
            'store_profile' => [
                'company_name' => $setting?->company_name ?? 'Cửa hàng',
                'company_address' => $setting?->company_address ?? '',
                'company_phone' => $setting?->company_phone ?? '',
                'tax_code' => $setting?->tax_code ?? null,
                'business_type_label' => $setting && $setting->business_type
                    ? (Setting::BUSINESS_TYPES[$setting->business_type] ?? $setting->business_type)
                    : null,
                'tax_method_label' => $setting && $setting->tax_method
                    ? (Setting::TAX_METHODS[$setting->tax_method] ?? $setting->tax_method)
                    : null,
                'primary_industry' => $setting?->primary_industry ?? null,
            ],
        ];
    }

    /**
     * Build aggregated tax declaration reference dataset across [$from, $to].
     * Does NOT emit eTax XML until official XSD is configured.
     *
     * @return array<string, mixed>
     */
    public function buildTaxDeclarationSummary(CarbonInterface $from, CarbonInterface $to): array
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

        /** @var TaxIndustryGroup|null $defaultGroup */
        $defaultGroup = $allGroups
            ->where('is_default', true)
            ->sortByDesc(static fn (TaxIndustryGroup $g): int => $g->is_active ? 1 : 0)
            ->first();

        $salesLedger = new ConfigurableSalesRevenueLedger();
        $salesRows = $salesLedger->rows($start, $end);
        $salesTotals = $salesLedger->totals($salesRows);

        // Aggregate exact gross, return, net by TaxIndustryGroup across [$start, $end]
        $groupBuckets = [];
        foreach ($allGroups as $gid => $groupModel) {
            if ($groupModel->is_active || $groupModel->is_default) {
                $groupBuckets[(int) $gid] = [
                    'group_id' => (int) $gid,
                    'group_code' => (string) $groupModel->code,
                    'group_name' => (string) $groupModel->name,
                    'vat_rate' => round((float) $groupModel->vat_rate, 2),
                    'pit_rate' => round((float) $groupModel->pit_rate, 2),
                    'gross_revenue' => 0,
                    'return_amount' => 0,
                    'net_revenue' => 0,
                ];
            }
        }

        // Accumulate from sales & sale_returns with exact total_amount allocation
        $this->accumulateDeclarationGroupAmounts($start, $end, $allGroups, $defaultGroup, $groupBuckets);

        $industryRows = [];
        $estVatTotal = 0;
        $estPitTotal = 0;

        foreach ($groupBuckets as $bucket) {
            $net = $bucket['gross_revenue'] - $bucket['return_amount'];
            $taxBase = max(0, $net);
            $estVat = (int) round($taxBase * $bucket['vat_rate'] / 100);
            $estPit = (int) round($taxBase * $bucket['pit_rate'] / 100);

            $estVatTotal += $estVat;
            $estPitTotal += $estPit;

            $industryRows[] = [
                'group_id' => $bucket['group_id'],
                'group_code' => $bucket['group_code'],
                'group_name' => $bucket['group_name'],
                'gross_revenue' => $bucket['gross_revenue'],
                'return_amount' => $bucket['return_amount'],
                'net_revenue' => $net,
                'vat_rate' => $bucket['vat_rate'],
                'estimated_vat' => $estVat,
                'pit_rate' => $bucket['pit_rate'],
                'estimated_pit' => $estPit,
                'estimated_total_tax' => $estVat + $estPit,
            ];
        }

        $cashReceiptsVnd = 0;
        $cashPaymentsVnd = 0;
        if (Schema::hasTable('cash_vouchers')) {
            $cvAgg = DB::table('cash_vouchers')
                ->whereNull('deleted_at')
                ->whereNull('transfer_pair_id')
                ->whereBetween('voucher_date', [$start, $end])
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN kind = ? THEN amount ELSE 0 END), 0) as receipt_cents,
                    COALESCE(SUM(CASE WHEN kind = ? THEN amount ELSE 0 END), 0) as payment_cents
                ", [CashVoucher::KIND_RECEIPT, CashVoucher::KIND_PAYMENT])
                ->first();

            $cashReceiptsVnd = (int) round(((int) ($cvAgg->receipt_cents ?? 0)) / 100);
            $cashPaymentsVnd = (int) round(((int) ($cvAgg->payment_cents ?? 0)) / 100);
        }

        $setting = Schema::hasTable('settings') ? Setting::without(['currency'])->first() : null;

        return [
            'disclaimer' => ConfigurableSalesRevenueLedger::DISCLAIMER,
            'reference_note' => TaxRevenueReportService::DISCLAIMER,
            'xml_etax_supported' => false,
            'xml_etax_note' => self::XML_ETAX_UNSUPPORTED_REASON,
            'period' => [
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
            ],
            'taxpayer' => [
                'company_name' => $setting?->company_name ?? '',
                'tax_code' => $setting?->tax_code ?? null,
                'address' => $setting?->company_address ?? '',
                'phone' => $setting?->company_phone ?? '',
                'business_type' => $setting?->business_type ?? null,
                'tax_method' => $setting?->tax_method ?? null,
                'primary_industry' => $setting?->primary_industry ?? null,
            ],
            'industry_groups' => $industryRows,
            'totals' => [
                'documents_count' => $salesRows->count(),
                'gross_revenue' => (int) ($salesTotals['gross_revenue'] ?? 0),
                'return_amount' => (int) ($salesTotals['return_amount'] ?? 0),
                'net_revenue' => (int) ($salesTotals['net_revenue'] ?? 0),
                'estimated_vat' => $estVatTotal,
                'estimated_pit' => $estPitTotal,
                'estimated_total_tax' => $estVatTotal + $estPitTotal,
            ],
            'cashbook_summary' => [
                'total_receipts' => $cashReceiptsVnd,
                'total_payments' => $cashPaymentsVnd,
                'net_cashflow' => $cashReceiptsVnd - $cashPaymentsVnd,
            ],
        ];
    }

    /**
     * @param \Illuminate\Support\Collection<int, TaxIndustryGroup> $allGroups
     * @param array<int, array<string, mixed>> $groupBuckets
     */
    private function accumulateDeclarationGroupAmounts(
        Carbon $start,
        Carbon $end,
        $allGroups,
        ?TaxIndustryGroup $defaultGroup,
        array &$groupBuckets
    ): void {
        $hasProdTaxCol = Schema::hasColumn('products', 'tax_industry_group_id');
        $hasCatTaxCol = Schema::hasColumn('categories', 'tax_industry_group_id');

        $ensureBucket = static function (int $gid) use (&$groupBuckets, $allGroups): void {
            if (isset($groupBuckets[$gid])) {
                return;
            }
            if ($gid > 0 && $allGroups->has($gid)) {
                $g = $allGroups->get($gid);
                $groupBuckets[$gid] = [
                    'group_id' => $gid,
                    'group_code' => (string) $g->code,
                    'group_name' => (string) $g->name,
                    'vat_rate' => round((float) $g->vat_rate, 2),
                    'pit_rate' => round((float) $g->pit_rate, 2),
                    'gross_revenue' => 0,
                    'return_amount' => 0,
                    'net_revenue' => 0,
                ];
            } else {
                $groupBuckets[0] = [
                    'group_id' => null,
                    'group_code' => 'CHUA_PHAN_NHOM',
                    'group_name' => 'Chưa phân nhóm ngành thuế',
                    'vat_rate' => 0.0,
                    'pit_rate' => 0.0,
                    'gross_revenue' => 0,
                    'return_amount' => 0,
                    'net_revenue' => 0,
                ];
            }
        };

        if (Schema::hasTable('sales')) {
            $sales = DB::table('sales')
                ->where('status', 'Completed')
                ->whereBetween('date', [$start, $end])
                ->get(['id', 'total_amount']);

            $saleIds = $sales->pluck('id')->map(static fn ($id) => (int) $id)->all();
            $linesBySale = collect();
            if (!empty($saleIds) && Schema::hasTable('sale_details')) {
                $cols = ['sd.id', 'sd.sale_id', 'sd.sub_total'];
                if ($hasProdTaxCol) {
                    $cols[] = 'p.tax_industry_group_id as product_tax_group_id';
                }
                if ($hasCatTaxCol) {
                    $cols[] = 'c.tax_industry_group_id as category_tax_group_id';
                }

                $linesBySale = DB::table('sale_details as sd')
                    ->leftJoin('products as p', 'p.id', '=', 'sd.product_id')
                    ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                    ->whereIn('sd.sale_id', $saleIds)
                    ->orderBy('sd.sale_id')
                    ->orderBy('sd.id')
                    ->get($cols)
                    ->groupBy('sale_id');
            }

            foreach ($sales as $sale) {
                $saleTotalVnd = max(0, (int) round(((int) $sale->total_amount) / 100));
                $sLines = $linesBySale->get((int) $sale->id, collect());

                if ($sLines->isEmpty()) {
                    $gid = $defaultGroup ? (int) $defaultGroup->id : 0;
                    $ensureBucket($gid);
                    $groupBuckets[$gid]['gross_revenue'] += $saleTotalVnd;
                    continue;
                }

                $linesSum = 0;
                $lastPosId = null;
                foreach ($sLines as $l) {
                    $sub = max(0, (int) round(((int) $l->sub_total) / 100));
                    $linesSum += $sub;
                    if ($sub > 0) {
                        $lastPosId = (int) $l->id;
                    }
                }

                $allocSoFar = 0;
                foreach ($sLines as $idx => $l) {
                    $lid = (int) $l->id;
                    $sub = max(0, (int) round(((int) $l->sub_total) / 100));
                    if ($saleTotalVnd <= 0) {
                        $alloc = 0;
                    } elseif ($linesSum <= 0) {
                        $alloc = $idx === 0 ? $saleTotalVnd : 0;
                    } elseif ($lid === $lastPosId) {
                        $alloc = max(0, $saleTotalVnd - $allocSoFar);
                    } elseif ($sub <= 0) {
                        $alloc = 0;
                    } else {
                        $alloc = max(0, (int) round($saleTotalVnd * $sub / $linesSum));
                        $allocSoFar += $alloc;
                    }

                    $pGid = $hasProdTaxCol && !empty($l->product_tax_group_id) ? (int) $l->product_tax_group_id : null;
                    $cGid = $hasCatTaxCol && !empty($l->category_tax_group_id) ? (int) $l->category_tax_group_id : null;
                    $gid = ($pGid && $allGroups->has($pGid))
                        ? $pGid
                        : (($cGid && $allGroups->has($cGid)) ? $cGid : ($defaultGroup ? (int) $defaultGroup->id : 0));

                    $ensureBucket($gid);
                    $groupBuckets[$gid]['gross_revenue'] += $alloc;
                }
            }
        }

        if (Schema::hasTable('sale_returns')) {
            $returns = DB::table('sale_returns')
                ->where('status', 'Completed')
                ->whereBetween('date', [$start, $end])
                ->get(['id', 'total_amount']);

            $retIds = $returns->pluck('id')->map(static fn ($id) => (int) $id)->all();
            $linesByRet = collect();
            if (!empty($retIds) && Schema::hasTable('sale_return_details')) {
                $cols = ['srd.id', 'srd.sale_return_id', 'srd.sub_total'];
                if ($hasProdTaxCol) {
                    $cols[] = 'p.tax_industry_group_id as product_tax_group_id';
                }
                if ($hasCatTaxCol) {
                    $cols[] = 'c.tax_industry_group_id as category_tax_group_id';
                }

                $linesByRet = DB::table('sale_return_details as srd')
                    ->leftJoin('products as p', 'p.id', '=', 'srd.product_id')
                    ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                    ->whereIn('srd.sale_return_id', $retIds)
                    ->orderBy('srd.sale_return_id')
                    ->orderBy('srd.id')
                    ->get($cols)
                    ->groupBy('sale_return_id');
            }

            foreach ($returns as $ret) {
                $retTotalVnd = max(0, (int) round(((int) $ret->total_amount) / 100));
                $rLines = $linesByRet->get((int) $ret->id, collect());

                if ($rLines->isEmpty()) {
                    $gid = $defaultGroup ? (int) $defaultGroup->id : 0;
                    $ensureBucket($gid);
                    $groupBuckets[$gid]['return_amount'] += $retTotalVnd;
                    continue;
                }

                $linesSum = 0;
                $lastPosId = null;
                foreach ($rLines as $l) {
                    $sub = max(0, (int) round(((int) $l->sub_total) / 100));
                    $linesSum += $sub;
                    if ($sub > 0) {
                        $lastPosId = (int) $l->id;
                    }
                }

                $allocSoFar = 0;
                foreach ($rLines as $idx => $l) {
                    $lid = (int) $l->id;
                    $sub = max(0, (int) round(((int) $l->sub_total) / 100));
                    if ($retTotalVnd <= 0) {
                        $alloc = 0;
                    } elseif ($linesSum <= 0) {
                        $alloc = $idx === 0 ? $retTotalVnd : 0;
                    } elseif ($lid === $lastPosId) {
                        $alloc = max(0, $retTotalVnd - $allocSoFar);
                    } elseif ($sub <= 0) {
                        $alloc = 0;
                    } else {
                        $alloc = max(0, (int) round($retTotalVnd * $sub / $linesSum));
                        $allocSoFar += $alloc;
                    }

                    $pGid = $hasProdTaxCol && !empty($l->product_tax_group_id) ? (int) $l->product_tax_group_id : null;
                    $cGid = $hasCatTaxCol && !empty($l->category_tax_group_id) ? (int) $l->category_tax_group_id : null;
                    $gid = ($pGid && $allGroups->has($pGid))
                        ? $pGid
                        : (($cGid && $allGroups->has($cGid)) ? $cGid : ($defaultGroup ? (int) $defaultGroup->id : 0));

                    $ensureBucket($gid);
                    $groupBuckets[$gid]['return_amount'] += $alloc;
                }
            }
        }
    }
}
