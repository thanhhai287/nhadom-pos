<?php

namespace Modules\Cashbook\Services;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Cashbook\Database\Seeders\CashbookDatabaseSeeder;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Sale\Entities\CashShift;
use Modules\Setting\Entities\Setting;

class CashbookService
{
    private const NON_CASH_METHODS = [
        'debt credit',
        'debt_credit',
        'credit',
        'points',
        'loyalty_points',
    ];

    public function ensureDefaultCatalog(): void
    {
        if (!Schema::hasTable('cash_accounts') || !Schema::hasTable('cash_voucher_types')) {
            return;
        }

        if (CashAccount::query()->count() === 0 || CashVoucherType::query()->count() === 0) {
            app(CashbookDatabaseSeeder::class)->run();
        }
    }

    public function isNonCashSettlementMethod(?string $method): bool
    {
        if ($method === null) {
            return false;
        }

        $normalized = strtolower(trim($method));
        if ($normalized === '') {
            return true;
        }

        return in_array($normalized, self::NON_CASH_METHODS, true);
    }

    public function resolveAccountForPaymentMethod(?string $paymentMethod): CashAccount
    {
        $this->ensureDefaultCatalog();

        $normalized = strtolower(trim((string) ($paymentMethod ?? 'cash')));
        $setting = Setting::without(['currency'])->first();

        [$settingColumn, $accountType, $fallbackCode] = match ($normalized) {
            'bank transfer', 'bank_transfer', 'chuyển khoản', 'cheque' => [
                'cash_account_bank_transfer_id',
                CashAccount::TYPE_BANK,
                CashAccount::CODE_BANK_MAIN,
            ],
            'card', 'credit card', 'thẻ' => [
                'cash_account_card_id',
                CashAccount::TYPE_BANK,
                CashAccount::CODE_BANK_MAIN,
            ],
            'e-wallet', 'ewallet', 'ví điện tử' => [
                'cash_account_ewallet_id',
                CashAccount::TYPE_EWALLET,
                CashAccount::CODE_EWALLET_MAIN,
            ],
            default => [
                'cash_account_cash_id',
                CashAccount::TYPE_CASH,
                CashAccount::CODE_CASH_MAIN,
            ],
        };

        if ($setting !== null && !empty($setting->{$settingColumn})) {
            $mapped = CashAccount::query()->find((int) $setting->{$settingColumn});
            if ($mapped !== null) {
                return $mapped;
            }
        }

        $account = CashAccount::query()
            ->where('type', $accountType)
            ->orderByDesc('is_active')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        if ($account !== null) {
            return $account;
        }

        $seedDefinition = collect(CashbookDatabaseSeeder::defaultAccounts())
            ->firstWhere('code', $fallbackCode) ?? CashbookDatabaseSeeder::defaultAccounts()[0];

        return CashAccount::firstOrCreate(
            ['code' => $seedDefinition['code']],
            $seedDefinition
        );
    }

    public function resolveVoucherType(?int $typeId, ?string $typeCode, string $kind): CashVoucherType
    {
        $this->ensureDefaultCatalog();

        $voucherType = null;
        if ($typeId !== null) {
            $voucherType = CashVoucherType::query()->find($typeId);
        } elseif ($typeCode !== null && trim($typeCode) !== '') {
            $cleanCode = trim($typeCode);
            $voucherType = CashVoucherType::query()->where('code', $cleanCode)->first();

            if ($voucherType === null) {
                $seedDef = collect(CashbookDatabaseSeeder::defaultVoucherTypes())
                    ->firstWhere('code', $cleanCode);
                if ($seedDef !== null) {
                    $voucherType = CashVoucherType::firstOrCreate(['code' => $cleanCode], $seedDef);
                }
            }
        }

        if ($voucherType === null) {
            throw ValidationException::withMessages([
                'type_id' => ['Loại phiếu thu/chi không tồn tại.'],
            ]);
        }

        if ($voucherType->kind !== $kind) {
            throw ValidationException::withMessages([
                'type_id' => ['Loại phiếu đã chọn không khớp với chiều Thu / Chi của chứng từ.'],
            ]);
        }

        return $voucherType;
    }

    /**
     * Record a receipt (PT-) or payment (PC-) voucher safely inside a DB transaction.
     * Deduplicates automatically if an active voucher already exists for (reference_type, reference_id, kind).
     *
     * Monetary input $data['amount'] is in whole VND and persisted as BIGINT × 100.
     */
    public function record(array $data): CashVoucher
    {
        $kind = (string) ($data['kind'] ?? '');
        if (!in_array($kind, [CashVoucher::KIND_RECEIPT, CashVoucher::KIND_PAYMENT], true)) {
            throw ValidationException::withMessages([
                'kind' => ['Loại phiếu phải là phiếu thu (receipt) hoặc phiếu chi (payment).'],
            ]);
        }

        $amountVnd = (int) round((float) ($data['amount'] ?? 0));
        if ($amountVnd <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Số tiền phiếu thu/chi phải lớn hơn 0.'],
            ]);
        }

        [$referenceType, $referenceId] = $this->extractMorph($data, 'reference');
        [$counterpartyType, $counterpartyId] = $this->extractMorph($data, 'counterparty');

        return DB::transaction(function () use (
            $data,
            $kind,
            $amountVnd,
            $referenceType,
            $referenceId,
            $counterpartyType,
            $counterpartyId
        ) {
            $this->ensureDefaultCatalog();

            if ($referenceType !== null && $referenceId !== null) {
                $existing = CashVoucher::query()
                    ->where('reference_type', $referenceType)
                    ->where('reference_id', $referenceId)
                    ->where('kind', $kind)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            $account = !empty($data['cash_account_id'])
                ? CashAccount::query()->whereKey((int) $data['cash_account_id'])->lockForUpdate()->first()
                : $this->resolveAccountForPaymentMethod($data['payment_method'] ?? 'cash');

            if ($account === null) {
                throw ValidationException::withMessages([
                    'cash_account_id' => ['Quỹ / tài khoản đã chọn không tồn tại.'],
                ]);
            }

            // Acquire row lock on target account to serialize concurrent ledger writes
            $account = CashAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            $voucherType = $this->resolveVoucherType(
                !empty($data['type_id']) ? (int) $data['type_id'] : null,
                isset($data['type_code']) ? (string) $data['type_code'] : null,
                $kind
            );

            $userId = array_key_exists('user_id', $data)
                ? ($data['user_id'] ? (int) $data['user_id'] : null)
                : auth()->id();

            if (array_key_exists('cash_shift_id', $data)) {
                $cashShiftId = $data['cash_shift_id'] ? (int) $data['cash_shift_id'] : null;
            } elseif ($account->type === CashAccount::TYPE_CASH && $userId !== null && Schema::hasTable('cash_shifts')) {
                $openShift = CashShift::query()
                    ->where('user_id', $userId)
                    ->where('status', 'open')
                    ->latest('id')
                    ->first();
                $cashShiftId = $openShift?->id;
            } else {
                $cashShiftId = null;
            }

            $voucherDate = !empty($data['voucher_date'])
                ? Carbon::parse($data['voucher_date'])
                : now();

            $affectsPnl = array_key_exists('affects_pnl', $data)
                ? (bool) $data['affects_pnl']
                : (bool) $voucherType->affects_pnl;

            $note = isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : null;

            $code = $this->generateNextVoucherCode($kind);

            return CashVoucher::create([
                'code' => $code,
                'kind' => $kind,
                'type_id' => $voucherType->id,
                'cash_account_id' => $account->id,
                'transfer_pair_id' => !empty($data['transfer_pair_id']) ? (int) $data['transfer_pair_id'] : null,
                'amount' => $amountVnd * 100,
                'counterparty_type' => $counterpartyType,
                'counterparty_id' => $counterpartyId,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'note' => $note,
                'user_id' => $userId,
                'cash_shift_id' => $cashShiftId,
                'voucher_date' => $voucherDate,
                'affects_pnl' => $affectsPnl,
            ]);
        });
    }

    /**
     * Synchronize (create, update, or void) a voucher linked to a source payment record.
     */
    public function syncByReference(Model $reference, string $kind, array $data): ?CashVoucher
    {
        return DB::transaction(function () use ($reference, $kind, $data) {
            $this->ensureDefaultCatalog();

            $referenceType = $reference->getMorphClass();
            $referenceId = (int) $reference->getKey();
            $amountVnd = (int) round((float) ($data['amount'] ?? 0));
            $paymentMethod = $data['payment_method'] ?? null;

            /** @var CashVoucher|null $existing */
            $existing = CashVoucher::query()
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->where('kind', $kind)
                ->lockForUpdate()
                ->first();

            if ($amountVnd <= 0 || $this->isNonCashSettlementMethod($paymentMethod)) {
                if ($existing !== null) {
                    $this->voidVoucher(
                        $existing,
                        $data['void_reason'] ?? 'Cập nhật chứng từ gốc không phát sinh dòng tiền thực'
                    );
                }
                return null;
            }

            if ($existing === null) {
                return $this->record(array_merge($data, [
                    'kind' => $kind,
                    'amount' => $amountVnd,
                    'reference' => $reference,
                ]));
            }

            $account = !empty($data['cash_account_id'])
                ? CashAccount::query()->whereKey((int) $data['cash_account_id'])->lockForUpdate()->firstOrFail()
                : $this->resolveAccountForPaymentMethod($paymentMethod);

            $voucherType = $this->resolveVoucherType(
                !empty($data['type_id']) ? (int) $data['type_id'] : null,
                isset($data['type_code']) ? (string) $data['type_code'] : null,
                $kind
            );

            [$counterpartyType, $counterpartyId] = $this->extractMorph($data, 'counterparty');

            $voucherDate = !empty($data['voucher_date'])
                ? Carbon::parse($data['voucher_date'])
                : $existing->voucher_date;

            $note = isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : $existing->note;

            $updatePayload = [
                'cash_account_id' => $account->id,
                'type_id' => $voucherType->id,
                'amount' => $amountVnd * 100,
                'counterparty_type' => $counterpartyType,
                'counterparty_id' => $counterpartyId,
                'voucher_date' => $voucherDate,
                'note' => $note,
                'affects_pnl' => array_key_exists('affects_pnl', $data)
                    ? (bool) $data['affects_pnl']
                    : (bool) $voucherType->affects_pnl,
            ];

            if (array_key_exists('cash_shift_id', $data)) {
                $updatePayload['cash_shift_id'] = $data['cash_shift_id'] ? (int) $data['cash_shift_id'] : null;
            }

            $existing->update($updatePayload);

            return $existing->fresh();
        });
    }

    /**
     * Transfer money between two accounts inside a single DB transaction.
     * Produces paired PC- (source) and PT- (destination) vouchers with affects_pnl = false.
     *
     * @return array{out: CashVoucher, in: CashVoucher}
     */
    public function transfer(array $data): array
    {
        $fromId = (int) ($data['from_account_id'] ?? 0);
        $toId = (int) ($data['to_account_id'] ?? 0);
        $amountVnd = (int) round((float) ($data['amount'] ?? 0));

        if ($fromId <= 0 || $toId <= 0) {
            throw ValidationException::withMessages([
                'from_account_id' => ['Vui lòng chọn đầy đủ quỹ nguồn và quỹ đích.'],
            ]);
        }

        if ($fromId === $toId) {
            throw ValidationException::withMessages([
                'to_account_id' => ['Quỹ nguồn và quỹ đích không được trùng nhau.'],
            ]);
        }

        if ($amountVnd <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Số tiền chuyển quỹ phải lớn hơn 0.'],
            ]);
        }

        return DB::transaction(function () use ($data, $fromId, $toId, $amountVnd) {
            // Lock accounts in deterministic ascending ID order to avoid deadlocks
            $orderedIds = [$fromId, $toId];
            sort($orderedIds);

            $lockedAccounts = CashAccount::query()
                ->whereIn('id', $orderedIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var CashAccount|null $fromAccount */
            $fromAccount = $lockedAccounts->get($fromId);
            /** @var CashAccount|null $toAccount */
            $toAccount = $lockedAccounts->get($toId);

            if ($fromAccount === null || $toAccount === null) {
                throw ValidationException::withMessages([
                    'from_account_id' => ['Một hoặc cả hai quỹ chuyển tiền không tồn tại.'],
                ]);
            }

            $userNote = isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : null;

            $outNote = sprintf(
                'Chuyển quỹ từ "%s" sang "%s"%s',
                $fromAccount->name,
                $toAccount->name,
                $userNote ? ' — ' . $userNote : ''
            );

            $inNote = sprintf(
                'Nhận chuyển quỹ từ "%s" vào "%s"%s',
                $fromAccount->name,
                $toAccount->name,
                $userNote ? ' — ' . $userNote : ''
            );

            $voucherDate = !empty($data['voucher_date']) ? Carbon::parse($data['voucher_date']) : now();
            $userId = array_key_exists('user_id', $data)
                ? ($data['user_id'] ? (int) $data['user_id'] : null)
                : auth()->id();
            $shiftId = array_key_exists('cash_shift_id', $data)
                ? ($data['cash_shift_id'] ? (int) $data['cash_shift_id'] : null)
                : null;

            $outVoucher = $this->record([
                'kind' => CashVoucher::KIND_PAYMENT,
                'type_code' => CashVoucherType::CODE_INTERNAL_TRANSFER_OUT,
                'cash_account_id' => $fromAccount->id,
                'amount' => $amountVnd,
                'voucher_date' => $voucherDate,
                'note' => $outNote,
                'user_id' => $userId,
                'cash_shift_id' => $shiftId,
                'affects_pnl' => false,
            ]);

            $inVoucher = $this->record([
                'kind' => CashVoucher::KIND_RECEIPT,
                'type_code' => CashVoucherType::CODE_INTERNAL_TRANSFER_IN,
                'cash_account_id' => $toAccount->id,
                'transfer_pair_id' => $outVoucher->id,
                'amount' => $amountVnd,
                'voucher_date' => $voucherDate,
                'note' => $inNote,
                'user_id' => $userId,
                'cash_shift_id' => $shiftId,
                'affects_pnl' => false,
            ]);

            $outVoucher->transfer_pair_id = $inVoucher->id;
            $outVoucher->saveQuietly();

            return [
                'out' => $outVoucher->fresh(['account', 'type']),
                'in' => $inVoucher->fresh(['account', 'type']),
            ];
        });
    }

    /**
     * Soft-delete a voucher with void_reason and activity_log audit trail.
     * If the voucher belongs to an internal transfer pair, voids both legs atomically.
     */
    public function voidVoucher(CashVoucher $voucher, ?string $reason = null): CashVoucher
    {
        return DB::transaction(function () use ($voucher, $reason) {
            /** @var CashVoucher $locked */
            $locked = CashVoucher::withTrashed()
                ->whereKey($voucher->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->trashed()) {
                return $locked;
            }

            $cleanReason = $reason !== null && trim($reason) !== ''
                ? trim($reason)
                : 'Hủy phiếu thu/chi';

            $locked->void_reason = $cleanReason;
            $locked->save();
            $locked->delete();

            if ($locked->transfer_pair_id !== null) {
                /** @var CashVoucher|null $pair */
                $pair = CashVoucher::withTrashed()
                    ->whereKey($locked->transfer_pair_id)
                    ->lockForUpdate()
                    ->first();

                if ($pair !== null && !$pair->trashed()) {
                    $pair->void_reason = $cleanReason;
                    $pair->save();
                    $pair->delete();
                }
            }

            return $locked;
        });
    }

    /**
     * Void all active cash vouchers linked to a given source reference model.
     */
    public function voidByReference(Model $reference, ?string $reason = null): int
    {
        if (!Schema::hasTable('cash_vouchers')) {
            return 0;
        }

        return DB::transaction(function () use ($reference, $reason) {
            $vouchers = CashVoucher::query()
                ->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey())
                ->lockForUpdate()
                ->get();

            $count = 0;
            foreach ($vouchers as $voucher) {
                $this->voidVoucher($voucher, $reason);
                $count++;
            }

            return $count;
        });
    }

    /**
     * Compute current whole-VND balance for one account or across all accounts up to optional timestamp/date.
     */
    public function balance(?int $cashAccountId = null, mixed $upTo = null): int
    {
        $openingQuery = DB::table('cash_accounts');
        if ($cashAccountId !== null) {
            $openingQuery->where('id', $cashAccountId);
        }
        $openingCents = (int) $openingQuery->sum('opening_balance');

        $voucherQuery = DB::table('cash_vouchers')->whereNull('deleted_at');
        if ($cashAccountId !== null) {
            $voucherQuery->where('cash_account_id', $cashAccountId);
        }
        if ($upTo !== null) {
            $voucherQuery->where('voucher_date', '<=', $this->normalizeUpToBoundary($upTo));
        }

        $sums = $voucherQuery
            ->selectRaw("
                COALESCE(SUM(CASE WHEN kind = 'receipt' THEN amount ELSE 0 END), 0) as receipt_cents,
                COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE 0 END), 0) as payment_cents
            ")
            ->first();

        $receiptCents = (int) ($sums->receipt_cents ?? 0);
        $paymentCents = (int) ($sums->payment_cents ?? 0);

        return (int) round(($openingCents + $receiptCents - $paymentCents) / 100);
    }

    /**
     * Compute Opening Balance, Total Receipts, Total Payments, and Closing Balance for a period.
     *
     * @param array<string, mixed> $filters
     * @return array{opening_balance: int, total_receipts: int, total_payments: int, closing_balance: int, is_filtered: bool}
     */
    public function periodSummary(array $filters = []): array
    {
        $cashAccountId = !empty($filters['cash_account_id']) ? (int) $filters['cash_account_id'] : null;
        $startDate = !empty($filters['start_date']) ? Carbon::parse($filters['start_date'])->startOfDay() : null;
        $endDate = !empty($filters['end_date']) ? Carbon::parse($filters['end_date'])->endOfDay() : null;

        $openingQuery = DB::table('cash_accounts');
        if ($cashAccountId !== null) {
            $openingQuery->where('id', $cashAccountId);
        }
        $baseOpeningCents = (int) $openingQuery->sum('opening_balance');

        if ($startDate !== null) {
            $beforeQuery = DB::table('cash_vouchers')
                ->whereNull('deleted_at')
                ->where('voucher_date', '<', $startDate);

            if ($cashAccountId !== null) {
                $beforeQuery->where('cash_account_id', $cashAccountId);
            }

            $beforeSums = $beforeQuery
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN kind = 'receipt' THEN amount ELSE 0 END), 0) as receipt_cents,
                    COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE 0 END), 0) as payment_cents
                ")
                ->first();

            $openingCents = $baseOpeningCents
                + (int) ($beforeSums->receipt_cents ?? 0)
                - (int) ($beforeSums->payment_cents ?? 0);
        } else {
            $openingCents = $baseOpeningCents;
        }

        $periodQuery = DB::table('cash_vouchers')->whereNull('deleted_at');
        if ($cashAccountId !== null) {
            $periodQuery->where('cash_account_id', $cashAccountId);
        }
        if ($startDate !== null) {
            $periodQuery->where('voucher_date', '>=', $startDate);
        }
        if ($endDate !== null) {
            $periodQuery->where('voucher_date', '<=', $endDate);
        }
        if (!empty($filters['kind']) && in_array($filters['kind'], [CashVoucher::KIND_RECEIPT, CashVoucher::KIND_PAYMENT], true)) {
            $periodQuery->where('kind', $filters['kind']);
        }
        if (!empty($filters['type_id'])) {
            $periodQuery->where('type_id', (int) $filters['type_id']);
        }
        if (!empty($filters['q']) && trim((string) $filters['q']) !== '') {
            $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $filters['q'])) . '%';
            $periodQuery->where(function ($sub) use ($kw) {
                $sub->where('code', 'like', $kw)
                    ->orWhere('note', 'like', $kw);
            });
        }

        $periodSums = $periodQuery
            ->selectRaw("
                COALESCE(SUM(CASE WHEN kind = 'receipt' THEN amount ELSE 0 END), 0) as receipt_cents,
                COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE 0 END), 0) as payment_cents
            ")
            ->first();

        $receiptCents = (int) ($periodSums->receipt_cents ?? 0);
        $paymentCents = (int) ($periodSums->payment_cents ?? 0);

        // Tồn cuối kỳ là số dư thật của quỹ tại cuối kỳ: luôn tính trên TOÀN BỘ phát sinh của quỹ
        // trong kỳ, không phụ thuộc bộ lọc loại phiếu / nhóm lý do / từ khóa (bộ lọc chỉ áp cho danh sách
        // và hai ô Tổng thu / Tổng chi).
        $isFiltered = !empty($filters['type_id'])
            || (!empty($filters['kind']) && in_array($filters['kind'], [CashVoucher::KIND_RECEIPT, CashVoucher::KIND_PAYMENT], true))
            || (!empty($filters['q']) && trim((string) $filters['q']) !== '');

        if ($isFiltered) {
            $fullPeriodQuery = DB::table('cash_vouchers')->whereNull('deleted_at');
            if ($cashAccountId !== null) {
                $fullPeriodQuery->where('cash_account_id', $cashAccountId);
            }
            if ($startDate !== null) {
                $fullPeriodQuery->where('voucher_date', '>=', $startDate);
            }
            if ($endDate !== null) {
                $fullPeriodQuery->where('voucher_date', '<=', $endDate);
            }

            $fullSums = $fullPeriodQuery
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN kind = 'receipt' THEN amount ELSE 0 END), 0) as receipt_cents,
                    COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE 0 END), 0) as payment_cents
                ")
                ->first();

            $closingCents = $openingCents
                + (int) ($fullSums->receipt_cents ?? 0)
                - (int) ($fullSums->payment_cents ?? 0);
        } else {
            $closingCents = $openingCents + $receiptCents - $paymentCents;
        }

        return [
            'opening_balance' => (int) round($openingCents / 100),
            'total_receipts' => (int) round($receiptCents / 100),
            'total_payments' => (int) round($paymentCents / 100),
            'closing_balance' => (int) round($closingCents / 100),
            'is_filtered' => $isFiltered,
        ];
    }

    /**
     * Compute per-account balances without N+1 queries.
     *
     * @return array<int, array{opening_balance: int, receipts: int, payments: int, current_balance: int}>
     */
    public function accountBalances(): array
    {
        $accounts = CashAccount::query()->orderBy('id')->get();
        $grouped = DB::table('cash_vouchers')
            ->whereNull('deleted_at')
            ->selectRaw("
                cash_account_id,
                COALESCE(SUM(CASE WHEN kind = 'receipt' THEN amount ELSE 0 END), 0) as receipt_cents,
                COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE 0 END), 0) as payment_cents
            ")
            ->groupBy('cash_account_id')
            ->get()
            ->keyBy('cash_account_id');

        $result = [];
        foreach ($accounts as $account) {
            $openingCents = (int) $account->getRawOriginal('opening_balance');
            $row = $grouped->get($account->id);
            $receiptCents = (int) ($row->receipt_cents ?? 0);
            $paymentCents = (int) ($row->payment_cents ?? 0);

            $result[(int) $account->id] = [
                'opening_balance' => (int) round($openingCents / 100),
                'receipts' => (int) round($receiptCents / 100),
                'payments' => (int) round($paymentCents / 100),
                'current_balance' => (int) round(($openingCents + $receiptCents - $paymentCents) / 100),
            ];
        }

        return $result;
    }

    /**
     * Summarize physical cash inflows and outflows in a CashShift from the Cashbook ledger.
     *
     * @return array{cash_in: int, cash_out: int, net_cash: int}
     */
    public function shiftCashSummary(int $shiftId): array
    {
        if (!Schema::hasTable('cash_vouchers') || !Schema::hasTable('cash_accounts')) {
            return [
                'cash_in' => 0,
                'cash_out' => 0,
                'net_cash' => 0,
            ];
        }

        $sums = DB::table('cash_vouchers')
            ->join('cash_accounts', 'cash_accounts.id', '=', 'cash_vouchers.cash_account_id')
            ->whereNull('cash_vouchers.deleted_at')
            ->where('cash_vouchers.cash_shift_id', $shiftId)
            ->where('cash_accounts.type', CashAccount::TYPE_CASH)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN cash_vouchers.kind = 'receipt' THEN cash_vouchers.amount ELSE 0 END), 0) as cash_in_cents,
                COALESCE(SUM(CASE WHEN cash_vouchers.kind = 'payment' THEN cash_vouchers.amount ELSE 0 END), 0) as cash_out_cents
            ")
            ->first();

        $cashInCents = (int) ($sums->cash_in_cents ?? 0);
        $cashOutCents = (int) ($sums->cash_out_cents ?? 0);

        return [
            'cash_in' => (int) round($cashInCents / 100),
            'cash_out' => (int) round($cashOutCents / 100),
            'net_cash' => (int) round(($cashInCents - $cashOutCents) / 100),
        ];
    }

    /**
     * @return array{0: ?string, 1: ?int}
     */
    private function extractMorph(array $data, string $key): array
    {
        if (!empty($data[$key]) && $data[$key] instanceof Model) {
            return [$data[$key]->getMorphClass(), (int) $data[$key]->getKey()];
        }

        $typeKey = $key . '_type';
        $idKey = $key . '_id';
        if (!empty($data[$typeKey]) && !empty($data[$idKey])) {
            return [(string) $data[$typeKey], (int) $data[$idKey]];
        }

        return [null, null];
    }

    /**
     * Sinh mã phiếu PT-/PC- duy nhất toàn hệ thống (mọi quỹ dùng chung một dãy số).
     *
     * Khóa dòng bộ đếm theo tiền tố (SELECT ... FOR UPDATE) nên hai giao dịch đồng thời — kể cả trên
     * hai quỹ khác nhau — luôn được tuần tự hóa và không thể nhận cùng một số. Phải được gọi bên trong
     * DB::transaction (record() đã bọc sẵn) để khóa được giữ tới lúc phiếu được ghi.
     */
    private function generateNextVoucherCode(string $kind): string
    {
        $prefix = $kind === CashVoucher::KIND_RECEIPT ? 'PT' : 'PC';

        if (!Schema::hasTable('cash_voucher_sequences')) {
            return $this->generateNextVoucherCodeWithoutSequence($kind, $prefix);
        }

        DB::table('cash_voucher_sequences')->insertOrIgnore([
            'prefix' => $prefix,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = DB::table('cash_voucher_sequences')
            ->where('prefix', $prefix)
            ->lockForUpdate()
            ->first();

        $nextNum = ((int) ($sequence->last_number ?? 0)) + 1;

        // Phòng trường hợp bộ đếm đi sau dữ liệu cũ (vd. phiếu nhập tay trước khi có bộ đếm).
        while (CashVoucher::withTrashed()->where('code', make_reference_id($prefix, $nextNum))->exists()) {
            $nextNum++;
        }

        DB::table('cash_voucher_sequences')
            ->where('prefix', $prefix)
            ->update(['last_number' => $nextNum, 'updated_at' => now()]);

        return make_reference_id($prefix, $nextNum);
    }

    /**
     * Cách sinh mã cũ, chỉ dùng khi chưa chạy migration bộ đếm.
     */
    private function generateNextVoucherCodeWithoutSequence(string $kind, string $prefix): string
    {
        $latest = CashVoucher::withTrashed()
            ->where('kind', $kind)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        $nextNum = 1;
        if ($latest !== null) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/', (string) $latest->code, $m)) {
                $nextNum = ((int) $m[1]) + 1;
            } else {
                $nextNum = ((int) $latest->id) + 1;
            }
        }

        do {
            $code = make_reference_id($prefix, $nextNum);
            $exists = CashVoucher::withTrashed()->where('code', $code)->exists();
            if ($exists) {
                $nextNum++;
            }
        } while ($exists);

        return $code;
    }

    private function normalizeUpToBoundary(mixed $upTo): Carbon
    {
        if ($upTo instanceof DateTimeInterface) {
            return Carbon::instance($upTo);
        }

        $raw = trim((string) $upTo);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return Carbon::parse($raw)->endOfDay();
        }

        return Carbon::parse($raw);
    }
}
