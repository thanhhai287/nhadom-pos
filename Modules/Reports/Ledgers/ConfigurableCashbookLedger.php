<?php

namespace Modules\Reports\Ledgers;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Reports\Contracts\LedgerTemplate;

class ConfigurableCashbookLedger implements LedgerTemplate
{
    public const KEY = 'cash_receipts_payments';

    public const DISCLAIMER = 'Mẫu khung tham khảo — cần kế toán đối chiếu mẫu sổ hiện hành trước khi nộp chính thức';

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Sổ chi tiết thu, chi quỹ hộ kinh doanh';
    }

    public function disclaimer(): string
    {
        return self::DISCLAIMER;
    }

    public function columns(): array
    {
        return [
            ['key' => 'record_date', 'label' => 'Ngày ghi sổ', 'align' => 'center', 'type' => 'text'],
            ['key' => 'voucher_code', 'label' => 'Số phiếu quỹ', 'align' => 'left', 'type' => 'text'],
            ['key' => 'voucher_date', 'label' => 'Ngày chứng từ', 'align' => 'center', 'type' => 'text'],
            ['key' => 'voucher_type', 'label' => 'Loại nghiệp vụ', 'align' => 'left', 'type' => 'text'],
            ['key' => 'account_name', 'label' => 'Quỹ / Tài khoản', 'align' => 'left', 'type' => 'text'],
            ['key' => 'description', 'label' => 'Diễn giải', 'align' => 'left', 'type' => 'text'],
            ['key' => 'receipt_amount', 'label' => 'Số tiền thu (₫)', 'align' => 'right', 'type' => 'money'],
            ['key' => 'payment_amount', 'label' => 'Số tiền chi (₫)', 'align' => 'right', 'type' => 'money'],
            ['key' => 'net_cashflow', 'label' => 'Chênh lệch thu - chi (₫)', 'align' => 'right', 'type' => 'money'],
        ];
    }

    public function rows(CarbonInterface $from, CarbonInterface $to): Collection
    {
        if (!Schema::hasTable('cash_vouchers') || !Schema::hasTable('cash_accounts')) {
            return collect();
        }

        $start = Carbon::instance($from);
        $end = Carbon::instance($to);

        $rawRows = DB::table('cash_vouchers as cv')
            ->join('cash_accounts as ca', 'ca.id', '=', 'cv.cash_account_id')
            ->leftJoin('cash_voucher_types as cvt', 'cvt.id', '=', 'cv.type_id')
            ->whereNull('cv.deleted_at')
            ->whereNull('cv.transfer_pair_id')
            ->whereBetween('cv.voucher_date', [$start, $end])
            ->select([
                'cv.id',
                'cv.code',
                'cv.kind',
                'cv.amount',
                'cv.voucher_date',
                'cv.note',
                'ca.name as account_name',
                'cvt.name as type_name',
            ])
            ->orderBy('cv.voucher_date')
            ->orderBy('cv.id')
            ->get();

        $rows = collect();
        foreach ($rawRows as $r) {
            $dt = Carbon::parse($r->voucher_date);
            $amountVnd = (int) round(((int) $r->amount) / 100);
            $isReceipt = $r->kind === CashVoucher::KIND_RECEIPT;
            $receiptVnd = $isReceipt ? $amountVnd : 0;
            $paymentVnd = $isReceipt ? 0 : $amountVnd;

            $rows->push([
                'record_date' => $dt->format('d/m/Y'),
                'voucher_code' => (string) $r->code,
                'voucher_date' => $dt->format('d/m/Y H:i'),
                'voucher_type' => (string) ($r->type_name ?: ($isReceipt ? 'Phiếu thu' : 'Phiếu chi')),
                'account_name' => (string) $r->account_name,
                'description' => (string) ($r->note ?: ($isReceipt ? 'Thu tiền vào quỹ' : 'Chi tiền từ quỹ')),
                'receipt_amount' => $receiptVnd,
                'payment_amount' => $paymentVnd,
                'net_cashflow' => $receiptVnd - $paymentVnd,
            ]);
        }

        return $rows;
    }

    public function totals(Collection $rows): array
    {
        $receiptTotal = (int) $rows->sum('receipt_amount');
        $paymentTotal = (int) $rows->sum('payment_amount');

        return [
            'record_date' => '',
            'voucher_code' => 'TỔNG CỘNG (' . $rows->count() . ' phiếu)',
            'voucher_date' => '',
            'voucher_type' => '',
            'account_name' => '',
            'description' => '',
            'receipt_amount' => $receiptTotal,
            'payment_amount' => $paymentTotal,
            'net_cashflow' => $receiptTotal - $paymentTotal,
        ];
    }
}
