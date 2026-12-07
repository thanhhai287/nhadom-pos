<?php

namespace Modules\People\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\DebtAdjustment;
use Modules\People\Entities\Supplier;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Services\CashShiftService;
use Modules\Setting\Entities\Setting;

class DebtService
{
    public const PAYMENT_METHOD_LABELS = [
        'cash' => 'Cash',
        'Cash' => 'Cash',
        'bank_transfer' => 'Bank Transfer',
        'Bank Transfer' => 'Bank Transfer',
        'card' => 'Card',
        'Card' => 'Card',
        'ewallet' => 'E-Wallet',
        'E-Wallet' => 'E-Wallet',
    ];

    public function __construct(
        private readonly CashbookService $cashbookService
    ) {
    }

    /**
     * Synchronize customers.debt_amount = SUM(sales.due_amount) + SUM(debt_adjustments.amount).
     * Returns synchronized whole-VND debt amount.
     */
    public function syncCustomerDebt(?int $customerId): int
    {
        if (!$customerId || !Schema::hasTable('customers') || !Schema::hasColumn('customers', 'debt_amount')) {
            return 0;
        }

        $dueSalesCents = Schema::hasTable('sales')
            ? (int) $this->applyDebtEligibleSalesFilter(DB::table('sales'))
                ->where('customer_id', $customerId)
                ->sum('due_amount')
            : 0;

        $adjustmentCents = Schema::hasTable('debt_adjustments')
            ? (int) DB::table('debt_adjustments')
                ->where('adjustable_type', Customer::class)
                ->where('adjustable_id', $customerId)
                ->sum('amount')
            : 0;

        $totalCents = $dueSalesCents + $adjustmentCents;

        $currentRaw = DB::table('customers')->where('id', $customerId)->value('debt_amount');
        if ($currentRaw !== null && (int) $currentRaw !== $totalCents) {
            DB::table('customers')
                ->where('id', $customerId)
                ->update(['debt_amount' => $totalCents]);
        }

        return (int) round($totalCents / 100);
    }

    /**
     * Synchronize suppliers.debt_amount = SUM(purchases.due_amount) + SUM(debt_adjustments.amount).
     * Returns synchronized whole-VND debt amount.
     */
    public function syncSupplierDebt(?int $supplierId): int
    {
        if (!$supplierId || !Schema::hasTable('suppliers') || !Schema::hasColumn('suppliers', 'debt_amount')) {
            return 0;
        }

        $duePurchaseCents = Schema::hasTable('purchases')
            ? (int) DB::table('purchases')
                ->where('supplier_id', $supplierId)
                ->where('status', '!=', 'Cancelled')
                ->sum('due_amount')
            : 0;

        $adjustmentCents = Schema::hasTable('debt_adjustments')
            ? (int) DB::table('debt_adjustments')
                ->where('adjustable_type', Supplier::class)
                ->where('adjustable_id', $supplierId)
                ->sum('amount')
            : 0;

        $totalCents = $duePurchaseCents + $adjustmentCents;

        $currentRaw = DB::table('suppliers')->where('id', $supplierId)->value('debt_amount');
        if ($currentRaw !== null && (int) $currentRaw !== $totalCents) {
            DB::table('suppliers')
                ->where('id', $supplierId)
                ->update(['debt_amount' => $totalCents]);
        }

        return (int) round($totalCents / 100);
    }

    /**
     * Recalculate all customer and supplier debts and backfill any missing customer public_debt_token.
     *
     * @return array{customers_updated: int, suppliers_updated: int, tokens_backfilled: int}
     */
    public function recalculateAll(): array
    {
        $tokensBackfilled = 0;
        $customersUpdated = 0;
        $suppliersUpdated = 0;

        $missingTokenIds = DB::table('customers')
            ->whereNull('public_debt_token')
            ->orWhere('public_debt_token', '')
            ->pluck('id');

        foreach ($missingTokenIds as $cid) {
            DB::table('customers')
                ->where('id', $cid)
                ->update(['public_debt_token' => (string) Str::uuid()]);
            $tokensBackfilled++;
        }

        $salesDueByCustomer = $this->applyDebtEligibleSalesFilter(DB::table('sales'))
            ->whereNotNull('customer_id')
            ->select('customer_id', DB::raw('COALESCE(SUM(due_amount), 0) as due_cents'))
            ->groupBy('customer_id')
            ->pluck('due_cents', 'customer_id');

        $adjByCustomer = Schema::hasTable('debt_adjustments')
            ? DB::table('debt_adjustments')
                ->where('adjustable_type', Customer::class)
                ->select('adjustable_id', DB::raw('COALESCE(SUM(amount), 0) as adj_cents'))
                ->groupBy('adjustable_id')
                ->pluck('adj_cents', 'adjustable_id')
            : collect();

        foreach (DB::table('customers')->select('id', 'debt_amount')->get() as $custRow) {
            $expectedCents = (int) ($salesDueByCustomer[$custRow->id] ?? 0)
                + (int) ($adjByCustomer[$custRow->id] ?? 0);
            if ((int) $custRow->debt_amount !== $expectedCents) {
                DB::table('customers')
                    ->where('id', $custRow->id)
                    ->update(['debt_amount' => $expectedCents]);
                $customersUpdated++;
            }
        }

        $purchasesDueBySupplier = DB::table('purchases')
            ->where('status', '!=', 'Cancelled')
            ->whereNotNull('supplier_id')
            ->select('supplier_id', DB::raw('COALESCE(SUM(due_amount), 0) as due_cents'))
            ->groupBy('supplier_id')
            ->pluck('due_cents', 'supplier_id');

        $adjBySupplier = Schema::hasTable('debt_adjustments')
            ? DB::table('debt_adjustments')
                ->where('adjustable_type', Supplier::class)
                ->select('adjustable_id', DB::raw('COALESCE(SUM(amount), 0) as adj_cents'))
                ->groupBy('adjustable_id')
                ->pluck('adj_cents', 'adjustable_id')
            : collect();

        foreach (DB::table('suppliers')->select('id', 'debt_amount')->get() as $supRow) {
            $expectedCents = (int) ($purchasesDueBySupplier[$supRow->id] ?? 0)
                + (int) ($adjBySupplier[$supRow->id] ?? 0);
            if ((int) $supRow->debt_amount !== $expectedCents) {
                DB::table('suppliers')
                    ->where('id', $supRow->id)
                    ->update(['debt_amount' => $expectedCents]);
                $suppliersUpdated++;
            }
        }

        return [
            'customers_updated' => $customersUpdated,
            'suppliers_updated' => $suppliersUpdated,
            'tokens_backfilled' => $tokensBackfilled,
        ];
    }

    /**
     * Resolve effective credit limit policy for a customer (per-customer overrides store defaults).
     *
     * @return array{limit_amount: ?int, limit_days: ?int, mode: string}
     */
    public function resolveEffectiveCreditPolicy(Customer $customer, ?Setting $setting = null): array
    {
        $setting = $setting ?? Setting::without(['currency'])->first();
        $custAttrs = $customer->getAttributes();
        $settingAttrs = $setting ? $setting->getAttributes() : [];

        $rawCustAmt = $custAttrs['credit_limit_amount'] ?? null;
        $rawCustDays = $custAttrs['credit_limit_days'] ?? null;
        $hasCustomPolicy = $rawCustAmt !== null || $rawCustDays !== null;

        $limitAmount = $rawCustAmt !== null
            ? (int) round(((int) $rawCustAmt) / 100)
            : (($settingAttrs['default_credit_limit_amount'] ?? null) !== null
                ? (int) round(((int) $settingAttrs['default_credit_limit_amount']) / 100)
                : null);

        $limitDays = $rawCustDays !== null
            ? (int) $rawCustDays
            : (($settingAttrs['default_credit_limit_days'] ?? null) !== null
                ? (int) $settingAttrs['default_credit_limit_days']
                : null);

        $custMode = strtolower((string) ($custAttrs['credit_limit_mode'] ?? Customer::CREDIT_MODE_BLOCK));
        $storeMode = strtolower((string) ($settingAttrs['default_credit_limit_mode'] ?? Customer::CREDIT_MODE_BLOCK));

        if ($hasCustomPolicy || $custMode === Customer::CREDIT_MODE_WARN) {
            $mode = in_array($custMode, [Customer::CREDIT_MODE_BLOCK, Customer::CREDIT_MODE_WARN], true)
                ? $custMode
                : Customer::CREDIT_MODE_BLOCK;
        } else {
            $mode = in_array($storeMode, [Customer::CREDIT_MODE_BLOCK, Customer::CREDIT_MODE_WARN], true)
                ? $storeMode
                : Customer::CREDIT_MODE_BLOCK;
        }

        return [
            'limit_amount' => $limitAmount,
            'limit_days' => $limitDays,
            'mode' => $mode,
        ];
    }

    /**
     * Evaluate customer credit limit by amount and overdue invoice age.
     *
     * @return array{
     *     violated: bool,
     *     blocked: bool,
     *     mode: string,
     *     current_debt: int,
     *     projected_debt: int,
     *     limit_amount: ?int,
     *     limit_days: ?int,
     *     oldest_debt_days: int,
     *     oldest_sale_reference: ?string,
     *     amount_exceeded: bool,
     *     days_exceeded: bool,
     *     messages: array<int, string>
     * }
     */
    public function evaluateCreditLimit(
        Customer $customer,
        int $additionalDueVnd = 0,
        ?Setting $setting = null
    ): array {
        $currentDebtVnd = $this->syncCustomerDebt((int) $customer->id);
        $projectedDebtVnd = $currentDebtVnd + max(0, $additionalDueVnd);
        $policy = $this->resolveEffectiveCreditPolicy($customer, $setting);

        $oldestSale = $this->applyDebtEligibleSalesFilter(Sale::query())
            ->where('customer_id', $customer->id)
            ->where('due_amount', '>', 0)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->first(['id', 'reference', 'date']);

        $oldestDebtDays = 0;
        if ($oldestSale !== null) {
            $rawSaleDate = $oldestSale->getAttributes()['date'] ?? null;
            if ($rawSaleDate) {
                $saleDay = Carbon::parse($rawSaleDate)->startOfDay();
                $today = now()->startOfDay();
                $oldestDebtDays = $saleDay->greaterThan($today) ? 0 : (int) $saleDay->diffInDays($today);
            }
        }

        $messages = [];
        $amountExceeded = false;
        $daysExceeded = false;

        if ($policy['limit_amount'] !== null && $projectedDebtVnd > $policy['limit_amount']) {
            $amountExceeded = true;
            $messages[] = sprintf(
                'Tổng công nợ sau đơn hàng (%s ₫) vượt hạn mức nợ tối đa (%s ₫).',
                number_format($projectedDebtVnd, 0, ',', '.'),
                number_format($policy['limit_amount'], 0, ',', '.')
            );
        }

        if ($policy['limit_days'] !== null && $oldestSale !== null && $oldestDebtDays > $policy['limit_days']) {
            $daysExceeded = true;
            $messages[] = sprintf(
                'Khách hàng đang có hóa đơn nợ %s quá hạn %d ngày (vượt giới hạn %d ngày).',
                $oldestSale->reference,
                $oldestDebtDays,
                $policy['limit_days']
            );
        }

        $violated = !empty($messages);

        return [
            'violated' => $violated,
            'blocked' => $violated && $policy['mode'] === Customer::CREDIT_MODE_BLOCK,
            'mode' => $policy['mode'],
            'current_debt' => $currentDebtVnd,
            'projected_debt' => $projectedDebtVnd,
            'limit_amount' => $policy['limit_amount'],
            'limit_days' => $policy['limit_days'],
            'oldest_debt_days' => $oldestDebtDays,
            'oldest_sale_reference' => $oldestSale?->reference,
            'amount_exceeded' => $amountExceeded,
            'days_exceeded' => $daysExceeded,
            'messages' => $messages,
        ];
    }

    /**
     * Collect customer debt with FIFO allocation across oldest unpaid Sales first.
     * Creates SalePayment per allocated invoice, PT- voucher(s) in Cashbook, and updates customers.debt_amount.
     *
     * @return array<string, mixed>
     */
    public function collectCustomerDebt(Customer $customerInput, array $data, ?User $user = null): array
    {
        $amountVnd = (int) round((float) ($data['amount'] ?? 0));
        if ($amountVnd <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Số tiền thu nợ phải lớn hơn 0.'],
            ]);
        }

        return DB::transaction(function () use ($customerInput, $data, $user, $amountVnd) {
            /** @var Customer $customer */
            $customer = Customer::query()->whereKey($customerInput->id)->lockForUpdate()->firstOrFail();

            $currentDebtVnd = $this->syncCustomerDebt($customer->id);
            if ($currentDebtVnd <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Khách hàng hiện không có công nợ cần thu.'],
                ]);
            }

            if ($amountVnd > $currentDebtVnd) {
                throw ValidationException::withMessages([
                    'amount' => [
                        sprintf(
                            'Số tiền thu nợ (%s ₫) không được vượt quá tổng công nợ hiện tại của khách (%s ₫).',
                            number_format($amountVnd, 0, ',', '.'),
                            number_format($currentDebtVnd, 0, ',', '.')
                        ),
                    ],
                ]);
            }

            [$methodLabel, $targetAccount, $shiftId] = $this->resolvePaymentChannel($data, $user);
            $paidAt = !empty($data['paid_at']) ? Carbon::parse($data['paid_at']) : now();
            $userNote = isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : null;

            $unpaidSales = $this->applyDebtEligibleSalesFilter(Sale::query())
                ->where('customer_id', $customer->id)
                ->where('due_amount', '>', 0)
                ->orderBy('date', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            $remainingToAllocate = $amountVnd;
            $allocations = [];
            $payments = [];
            $vouchers = [];

            foreach ($unpaidSales as $sale) {
                if ($remainingToAllocate <= 0) {
                    break;
                }

                $saleAttrs = $sale->getAttributes();
                $saleDueVnd = (int) round(((int) ($saleAttrs['due_amount'] ?? 0)) / 100);
                if ($saleDueVnd <= 0) {
                    continue;
                }

                $allocatedVnd = min($remainingToAllocate, $saleDueVnd);
                $newDueVnd = $saleDueVnd - $allocatedVnd;
                $oldPaidVnd = (int) round(((int) ($saleAttrs['paid_amount'] ?? 0)) / 100);
                $newPaidVnd = $oldPaidVnd + $allocatedVnd;
                $nextPaymentStatus = $newDueVnd === 0 ? 'Paid' : 'Partial';

                $paymentNote = $userNote
                    ? sprintf('Thu nợ đơn %s — %s', $sale->reference, $userNote)
                    : sprintf('Thu công nợ khách hàng đơn %s', $sale->reference);

                $payment = new SalePayment([
                    'date' => $paidAt->format('Y-m-d H:i:s'),
                    'reference' => 'DEBT/' . $sale->reference,
                    'amount' => $allocatedVnd, // SalePayment mutator multiplies by 100
                    'sale_id' => $sale->id,
                    'payment_method' => $methodLabel,
                    'note' => $paymentNote,
                ]);
                $payment->cashbookTypeCode = CashVoucherType::CODE_CUSTOMER_DEBT_COLLECTION;
                $payment->cashbookAccountId = $targetAccount->id;
                $payment->cashbookShiftId = $shiftId;
                $payment->save();

                $sale->update([
                    'paid_amount' => $newPaidVnd * 100,
                    'due_amount' => $newDueVnd * 100,
                    'payment_status' => $nextPaymentStatus,
                ]);

                $voucher = CashVoucher::query()
                    ->where('reference_type', $payment->getMorphClass())
                    ->where('reference_id', $payment->id)
                    ->where('kind', CashVoucher::KIND_RECEIPT)
                    ->first();

                $payments[] = $payment;
                if ($voucher !== null) {
                    $vouchers[] = $voucher;
                }

                $allocations[] = [
                    'sale_id' => $sale->id,
                    'reference' => $sale->reference,
                    'allocated_amount' => $allocatedVnd,
                    'remaining_due' => $newDueVnd,
                    'payment_status' => $nextPaymentStatus,
                    'sale_payment_id' => $payment->id,
                    'voucher_id' => $voucher?->id,
                    'voucher_code' => $voucher?->code,
                ];

                $remainingToAllocate -= $allocatedVnd;
            }

            // If customer still had positive debt from opening-balance DebtAdjustment without an invoice
            if ($remainingToAllocate > 0) {
                $adjustment = DebtAdjustment::create([
                    'adjustable_type' => $customer->getMorphClass(),
                    'adjustable_id' => $customer->id,
                    'amount' => -$remainingToAllocate * 100,
                    'note' => $userNote ?: 'Thu công nợ đầu kỳ / điều chỉnh của khách hàng',
                    'user_id' => $user?->id ?? auth()->id(),
                    'adjusted_at' => $paidAt,
                ]);

                $voucher = $this->cashbookService->record([
                    'kind' => CashVoucher::KIND_RECEIPT,
                    'type_code' => CashVoucherType::CODE_CUSTOMER_DEBT_COLLECTION,
                    'cash_account_id' => $targetAccount->id,
                    'amount' => $remainingToAllocate,
                    'counterparty' => $customer,
                    'reference' => $adjustment,
                    'voucher_date' => $paidAt,
                    'user_id' => $user?->id ?? auth()->id(),
                    'cash_shift_id' => $shiftId,
                    'note' => $adjustment->note,
                ]);

                $vouchers[] = $voucher;
                $allocations[] = [
                    'sale_id' => null,
                    'reference' => 'ADJ#' . $adjustment->id,
                    'allocated_amount' => $remainingToAllocate,
                    'remaining_due' => 0,
                    'payment_status' => 'Paid',
                    'sale_payment_id' => null,
                    'voucher_id' => $voucher->id,
                    'voucher_code' => $voucher->code,
                ];
            }

            $remainingDebtVnd = $this->syncCustomerDebt($customer->id);
            if ($remainingDebtVnd <= 0 && $customer->next_reminder_at !== null) {
                $customer->next_reminder_at = null;
                $customer->saveQuietly();
            }

            return [
                'customer' => $customer->fresh(),
                'collected_amount' => $amountVnd,
                'remaining_debt' => $remainingDebtVnd,
                'allocations' => $allocations,
                'payments' => $payments,
                'vouchers' => $vouchers,
            ];
        });
    }

    /**
     * Pay supplier debt with FIFO allocation across oldest unpaid Purchases first.
     * Creates PurchasePayment per allocated purchase, PC- voucher(s) in Cashbook, and updates suppliers.debt_amount.
     *
     * @return array<string, mixed>
     */
    public function paySupplierDebt(Supplier $supplierInput, array $data, ?User $user = null): array
    {
        $amountVnd = (int) round((float) ($data['amount'] ?? 0));
        if ($amountVnd <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Số tiền trả nợ nhà cung cấp phải lớn hơn 0.'],
            ]);
        }

        return DB::transaction(function () use ($supplierInput, $data, $user, $amountVnd) {
            /** @var Supplier $supplier */
            $supplier = Supplier::query()->whereKey($supplierInput->id)->lockForUpdate()->firstOrFail();

            $currentDebtVnd = $this->syncSupplierDebt($supplier->id);
            if ($currentDebtVnd <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Nhà cung cấp hiện không có công nợ cần thanh toán.'],
                ]);
            }

            if ($amountVnd > $currentDebtVnd) {
                throw ValidationException::withMessages([
                    'amount' => [
                        sprintf(
                            'Số tiền trả nợ (%s ₫) không được vượt quá công nợ hiện tại với nhà cung cấp (%s ₫).',
                            number_format($amountVnd, 0, ',', '.'),
                            number_format($currentDebtVnd, 0, ',', '.')
                        ),
                    ],
                ]);
            }

            [$methodLabel, $targetAccount, $shiftId] = $this->resolvePaymentChannel($data, $user);
            $paidAt = !empty($data['paid_at']) ? Carbon::parse($data['paid_at']) : now();
            $userNote = isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : null;

            $unpaidPurchases = Purchase::query()
                ->where('supplier_id', $supplier->id)
                ->where('status', '!=', 'Cancelled')
                ->where('due_amount', '>', 0)
                ->orderBy('date', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            $remainingToAllocate = $amountVnd;
            $allocations = [];
            $payments = [];
            $vouchers = [];

            foreach ($unpaidPurchases as $purchase) {
                if ($remainingToAllocate <= 0) {
                    break;
                }

                $purchaseAttrs = $purchase->getAttributes();
                $purchaseDueVnd = (int) round(((int) ($purchaseAttrs['due_amount'] ?? 0)) / 100);
                if ($purchaseDueVnd <= 0) {
                    continue;
                }

                $allocatedVnd = min($remainingToAllocate, $purchaseDueVnd);
                $newDueVnd = $purchaseDueVnd - $allocatedVnd;
                $oldPaidVnd = (int) round(((int) ($purchaseAttrs['paid_amount'] ?? 0)) / 100);
                $newPaidVnd = $oldPaidVnd + $allocatedVnd;
                $nextPaymentStatus = $newDueVnd === 0 ? 'Paid' : 'Partial';

                $paymentNote = $userNote
                    ? sprintf('Trả nợ phiếu nhập %s — %s', $purchase->reference, $userNote)
                    : sprintf('Chi trả nợ nhà cung cấp phiếu %s', $purchase->reference);

                $payment = new PurchasePayment([
                    'date' => $paidAt->format('Y-m-d H:i:s'),
                    'reference' => 'DEBT/' . $purchase->reference,
                    'amount' => $allocatedVnd, // PurchasePayment mutator multiplies by 100
                    'purchase_id' => $purchase->id,
                    'payment_method' => $methodLabel,
                    'note' => $paymentNote,
                ]);
                $payment->cashbookTypeCode = CashVoucherType::CODE_SUPPLIER_DEBT_PAYMENT;
                $payment->cashbookAccountId = $targetAccount->id;
                $payment->cashbookShiftId = $shiftId;
                $payment->save();

                $purchase->update([
                    'paid_amount' => $newPaidVnd * 100,
                    'due_amount' => $newDueVnd * 100,
                    'payment_status' => $nextPaymentStatus,
                ]);

                $voucher = CashVoucher::query()
                    ->where('reference_type', $payment->getMorphClass())
                    ->where('reference_id', $payment->id)
                    ->where('kind', CashVoucher::KIND_PAYMENT)
                    ->first();

                $payments[] = $payment;
                if ($voucher !== null) {
                    $vouchers[] = $voucher;
                }

                $allocations[] = [
                    'purchase_id' => $purchase->id,
                    'reference' => $purchase->reference,
                    'allocated_amount' => $allocatedVnd,
                    'remaining_due' => $newDueVnd,
                    'payment_status' => $nextPaymentStatus,
                    'purchase_payment_id' => $payment->id,
                    'voucher_id' => $voucher?->id,
                    'voucher_code' => $voucher?->code,
                ];

                $remainingToAllocate -= $allocatedVnd;
            }

            if ($remainingToAllocate > 0) {
                $adjustment = DebtAdjustment::create([
                    'adjustable_type' => $supplier->getMorphClass(),
                    'adjustable_id' => $supplier->id,
                    'amount' => -$remainingToAllocate * 100,
                    'note' => $userNote ?: 'Chi trả công nợ đầu kỳ / điều chỉnh nhà cung cấp',
                    'user_id' => $user?->id ?? auth()->id(),
                    'adjusted_at' => $paidAt,
                ]);

                $voucher = $this->cashbookService->record([
                    'kind' => CashVoucher::KIND_PAYMENT,
                    'type_code' => CashVoucherType::CODE_SUPPLIER_DEBT_PAYMENT,
                    'cash_account_id' => $targetAccount->id,
                    'amount' => $remainingToAllocate,
                    'counterparty' => $supplier,
                    'reference' => $adjustment,
                    'voucher_date' => $paidAt,
                    'user_id' => $user?->id ?? auth()->id(),
                    'cash_shift_id' => $shiftId,
                    'note' => $adjustment->note,
                ]);

                $vouchers[] = $voucher;
                $allocations[] = [
                    'purchase_id' => null,
                    'reference' => 'ADJ#' . $adjustment->id,
                    'allocated_amount' => $remainingToAllocate,
                    'remaining_due' => 0,
                    'payment_status' => 'Paid',
                    'purchase_payment_id' => null,
                    'voucher_id' => $voucher->id,
                    'voucher_code' => $voucher->code,
                ];
            }

            $remainingDebtVnd = $this->syncSupplierDebt($supplier->id);
            if ($remainingDebtVnd <= 0 && $supplier->next_reminder_at !== null) {
                $supplier->next_reminder_at = null;
                $supplier->saveQuietly();
            }

            return [
                'supplier' => $supplier->fresh(),
                'paid_amount' => $amountVnd,
                'remaining_debt' => $remainingDebtVnd,
                'allocations' => $allocations,
                'payments' => $payments,
                'vouchers' => $vouchers,
            ];
        });
    }

    /**
     * Record a manual/opening debt adjustment with audit trail and sync debt_amount.
     */
    public function adjustDebt(
        Customer|Supplier $entity,
        int $signedAmountVnd,
        string $note,
        ?User $user = null
    ): DebtAdjustment {
        if ($signedAmountVnd === 0) {
            throw ValidationException::withMessages([
                'amount' => ['Số tiền điều chỉnh công nợ phải khác 0.'],
            ]);
        }

        $cleanNote = trim($note);
        if ($cleanNote === '') {
            throw ValidationException::withMessages([
                'note' => ['Vui lòng nhập lý do điều chỉnh công nợ.'],
            ]);
        }

        return DB::transaction(function () use ($entity, $signedAmountVnd, $cleanNote, $user) {
            if ($entity instanceof Customer) {
                Customer::query()->whereKey($entity->id)->lockForUpdate()->firstOrFail();
            } else {
                Supplier::query()->whereKey($entity->id)->lockForUpdate()->firstOrFail();
            }

            $adjustment = DebtAdjustment::create([
                'adjustable_type' => $entity->getMorphClass(),
                'adjustable_id' => $entity->id,
                'amount' => $signedAmountVnd * 100,
                'note' => $cleanNote,
                'user_id' => $user?->id ?? auth()->id(),
                'adjusted_at' => now(),
            ]);

            if ($entity instanceof Customer) {
                $this->syncCustomerDebt($entity->id);
            } else {
                $this->syncSupplierDebt($entity->id);
            }

            return $adjustment;
        });
    }

    /**
     * Build Vietnamese reminder message, 7-day signed public URL (token-only, NO sequential ID), and Zalo deep link.
     *
     * @return array{signed_url: string, expires_at: string, message: string, zalo_url: string, debt_amount: int}
     */
    public function buildCustomerReminderPayload(Customer $customer, ?Carbon $expiresAt = null): array
    {
        $token = $customer->ensurePublicDebtToken();
        $debtVnd = $this->syncCustomerDebt((int) $customer->id);
        $expiry = $expiresAt ?? now()->addDays(7);

        $signedUrl = URL::temporarySignedRoute(
            'public.customer-debt.show',
            $expiry,
            ['token' => $token]
        );

        $storeName = settings()->company_name ?: 'Nhà Đòm POS';
        $formattedDebt = format_currency($debtVnd);

        $message = sprintf(
            'Kính chào Anh/Chị %s, %s xin phép thông báo tổng công nợ hiện tại của Anh/Chị là %s. Anh/Chị vui lòng xem chi tiết các hóa đơn còn nợ và quét mã VietQR thanh toán (link có hiệu lực 7 ngày) tại: %s . Xin chân thành cảm ơn Quý khách!',
            $customer->customer_name,
            $storeName,
            $formattedDebt,
            $signedUrl
        );

        $rawPhone = $customer->customer_phone && $customer->customer_phone !== '0000000000'
            ? $customer->customer_phone
            : ($customer->phone_normalized ?? '');
        $phoneDigits = preg_replace('/\D+/', '', (string) $rawPhone) ?? '';
        $zaloUrl = $phoneDigits !== '' ? 'https://zalo.me/' . $phoneDigits : 'https://zalo.me';

        return [
            'signed_url' => $signedUrl,
            'expires_at' => $expiry->format('d/m/Y H:i'),
            'message' => $message,
            'zalo_url' => $zaloUrl,
            'debt_amount' => $debtVnd,
        ];
    }

    /**
     * Customer Aging Report grouped into 0–30 days, 31–60 days, and > 60 days.
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{bucket_0_30: int, bucket_31_60: int, bucket_over_60: int, total_debt: int}
     * }
     */
    public function customerAgingReport(array $filters = [], ?Carbon $asOf = null): array
    {
        $asOfDay = ($asOf ? Carbon::instance($asOf) : now())->startOfDay();

        $customerQuery = Customer::query()
            ->where('id', '!=', 1)
            ->orderByDesc('debt_amount')
            ->orderBy('customer_name');

        if (!empty($filters['q']) && trim((string) $filters['q']) !== '') {
            $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $filters['q'])) . '%';
            $customerQuery->where(function ($sub) use ($kw) {
                $sub->where('customer_name', 'like', $kw)
                    ->orWhere('customer_phone', 'like', $kw)
                    ->orWhere('phone_normalized', 'like', $kw);
            });
        }

        if (!empty($filters['due_reminder_only'])) {
            $customerQuery->whereNotNull('next_reminder_at')
                ->where('next_reminder_at', '<=', now());
        }

        if (empty($filters['include_zero'])) {
            $customerQuery->where('debt_amount', '>', 0);
        }

        $customers = $customerQuery->get();
        if ($customers->isEmpty()) {
            return [
                'rows' => [],
                'totals' => [
                    'bucket_0_30' => 0,
                    'bucket_31_60' => 0,
                    'bucket_over_60' => 0,
                    'total_debt' => 0,
                ],
            ];
        }

        $customerIds = $customers->pluck('id')->all();

        $sales = $this->applyDebtEligibleSalesFilter(DB::table('sales'))
            ->whereIn('customer_id', $customerIds)
            ->where('due_amount', '>', 0)
            ->select('id', 'customer_id', 'reference', 'date', 'due_amount')
            ->orderBy('date', 'asc')
            ->get()
            ->groupBy('customer_id');

        $adjustments = Schema::hasTable('debt_adjustments')
            ? DB::table('debt_adjustments')
                ->where('adjustable_type', Customer::class)
                ->whereIn('adjustable_id', $customerIds)
                ->select('id', 'adjustable_id', 'amount', 'adjusted_at')
                ->orderBy('adjusted_at', 'asc')
                ->get()
                ->groupBy('adjustable_id')
            : collect();

        $rows = [];
        $totals = [
            'bucket_0_30' => 0,
            'bucket_31_60' => 0,
            'bucket_over_60' => 0,
            'total_debt' => 0,
        ];

        foreach ($customers as $customer) {
            $custSales = $sales->get($customer->id, collect());
            $custAdjs = $adjustments->get($customer->id, collect());

            $buckets = $this->computeEntityAgingBuckets($custSales, $custAdjs, $asOfDay, 'date');
            if (empty($filters['include_zero']) && $buckets['total_debt'] <= 0) {
                continue;
            }

            $rows[] = [
                'customer' => $customer,
                'invoice_count' => $custSales->count(),
                'oldest_days' => $buckets['oldest_days'],
                'bucket_0_30' => $buckets['bucket_0_30'],
                'bucket_31_60' => $buckets['bucket_31_60'],
                'bucket_over_60' => $buckets['bucket_over_60'],
                'total_debt' => $buckets['total_debt'],
                'is_reminder_due' => $customer->next_reminder_at !== null && $customer->next_reminder_at->lte(now()),
            ];

            $totals['bucket_0_30'] += $buckets['bucket_0_30'];
            $totals['bucket_31_60'] += $buckets['bucket_31_60'];
            $totals['bucket_over_60'] += $buckets['bucket_over_60'];
            $totals['total_debt'] += $buckets['total_debt'];
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Supplier Aging Report grouped into 0–30 days, 31–60 days, and > 60 days.
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{bucket_0_30: int, bucket_31_60: int, bucket_over_60: int, total_debt: int}
     * }
     */
    public function supplierAgingReport(array $filters = [], ?Carbon $asOf = null): array
    {
        $asOfDay = ($asOf ? Carbon::instance($asOf) : now())->startOfDay();

        $supplierQuery = Supplier::query()
            ->orderByDesc('debt_amount')
            ->orderBy('supplier_name');

        if (!empty($filters['q']) && trim((string) $filters['q']) !== '') {
            $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $filters['q'])) . '%';
            $supplierQuery->where(function ($sub) use ($kw) {
                $sub->where('supplier_name', 'like', $kw)
                    ->orWhere('supplier_phone', 'like', $kw);
            });
        }

        if (empty($filters['include_zero'])) {
            $supplierQuery->where('debt_amount', '>', 0);
        }

        $suppliers = $supplierQuery->get();
        if ($suppliers->isEmpty()) {
            return [
                'rows' => [],
                'totals' => [
                    'bucket_0_30' => 0,
                    'bucket_31_60' => 0,
                    'bucket_over_60' => 0,
                    'total_debt' => 0,
                ],
            ];
        }

        $supplierIds = $suppliers->pluck('id')->all();

        $purchases = DB::table('purchases')
            ->whereIn('supplier_id', $supplierIds)
            ->where('status', '!=', 'Cancelled')
            ->where('due_amount', '>', 0)
            ->select('id', 'supplier_id', 'reference', 'date', 'due_amount')
            ->orderBy('date', 'asc')
            ->get()
            ->groupBy('supplier_id');

        $adjustments = Schema::hasTable('debt_adjustments')
            ? DB::table('debt_adjustments')
                ->where('adjustable_type', Supplier::class)
                ->whereIn('adjustable_id', $supplierIds)
                ->select('id', 'adjustable_id', 'amount', 'adjusted_at')
                ->orderBy('adjusted_at', 'asc')
                ->get()
                ->groupBy('adjustable_id')
            : collect();

        $rows = [];
        $totals = [
            'bucket_0_30' => 0,
            'bucket_31_60' => 0,
            'bucket_over_60' => 0,
            'total_debt' => 0,
        ];

        foreach ($suppliers as $supplier) {
            $supPurchases = $purchases->get($supplier->id, collect());
            $supAdjs = $adjustments->get($supplier->id, collect());

            $buckets = $this->computeEntityAgingBuckets($supPurchases, $supAdjs, $asOfDay, 'date');
            if (empty($filters['include_zero']) && $buckets['total_debt'] <= 0) {
                continue;
            }

            $rows[] = [
                'supplier' => $supplier,
                'invoice_count' => $supPurchases->count(),
                'oldest_days' => $buckets['oldest_days'],
                'bucket_0_30' => $buckets['bucket_0_30'],
                'bucket_31_60' => $buckets['bucket_31_60'],
                'bucket_over_60' => $buckets['bucket_over_60'],
                'total_debt' => $buckets['total_debt'],
            ];

            $totals['bucket_0_30'] += $buckets['bucket_0_30'];
            $totals['bucket_31_60'] += $buckets['bucket_31_60'];
            $totals['bucket_over_60'] += $buckets['bucket_over_60'];
            $totals['total_debt'] += $buckets['total_debt'];
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * @return array{0: string, 1: CashAccount, 2: ?int}
     */
    private function resolvePaymentChannel(array $data, ?User $user): array
    {
        $rawMethod = (string) ($data['payment_method'] ?? 'Cash');
        $methodLabel = self::PAYMENT_METHOD_LABELS[$rawMethod] ?? 'Cash';

        if (!empty($data['cash_account_id'])) {
            $account = CashAccount::query()->find((int) $data['cash_account_id']);
            if ($account === null) {
                throw ValidationException::withMessages([
                    'cash_account_id' => ['Quỹ / tài khoản đã chọn không tồn tại.'],
                ]);
            }
            if ($account->type === CashAccount::TYPE_BANK && $methodLabel === 'Cash') {
                $methodLabel = 'Bank Transfer';
            } elseif ($account->type === CashAccount::TYPE_EWALLET && $methodLabel === 'Cash') {
                $methodLabel = 'E-Wallet';
            }
        } else {
            $account = $this->cashbookService->resolveAccountForPaymentMethod($methodLabel);
        }

        $shiftId = null;
        if (array_key_exists('cash_shift_id', $data)) {
            $shiftId = $data['cash_shift_id'] ? (int) $data['cash_shift_id'] : null;
        } elseif ($account->type === CashAccount::TYPE_CASH && $user !== null) {
            $openShift = app(CashShiftService::class)->getOpenShiftForUser($user);
            $shiftId = $openShift?->id;
        }

        return [$methodLabel, $account, $shiftId];
    }

    /**
     * @param iterable<int, object> $invoices
     * @param iterable<int, object> $adjustments
     * @return array{bucket_0_30: int, bucket_31_60: int, bucket_over_60: int, total_debt: int, oldest_days: int}
     */
    private function computeEntityAgingBuckets(
        iterable $invoices,
        iterable $adjustments,
        Carbon $asOfDay,
        string $dateField
    ): array {
        $b0_30 = 0;
        $b31_60 = 0;
        $bOver60 = 0;
        $oldestDays = 0;
        $negativeCreditVnd = 0;

        foreach ($invoices as $inv) {
            $dueVnd = (int) round(((int) $inv->due_amount) / 100);
            if ($dueVnd <= 0) {
                continue;
            }

            $invDay = Carbon::parse($inv->{$dateField})->startOfDay();
            $ageDays = $invDay->greaterThan($asOfDay) ? 0 : (int) $invDay->diffInDays($asOfDay);
            $oldestDays = max($oldestDays, $ageDays);

            if ($ageDays <= 30) {
                $b0_30 += $dueVnd;
            } elseif ($ageDays <= 60) {
                $b31_60 += $dueVnd;
            } else {
                $bOver60 += $dueVnd;
            }
        }

        foreach ($adjustments as $adj) {
            $adjVnd = (int) round(((int) $adj->amount) / 100);
            if ($adjVnd === 0) {
                continue;
            }

            if ($adjVnd > 0) {
                $adjDay = Carbon::parse($adj->adjusted_at)->startOfDay();
                $ageDays = $adjDay->greaterThan($asOfDay) ? 0 : (int) $adjDay->diffInDays($asOfDay);
                $oldestDays = max($oldestDays, $ageDays);

                if ($ageDays <= 30) {
                    $b0_30 += $adjVnd;
                } elseif ($ageDays <= 60) {
                    $b31_60 += $adjVnd;
                } else {
                    $bOver60 += $adjVnd;
                }
            } else {
                $negativeCreditVnd += abs($adjVnd);
            }
        }

        // Apply negative adjustments FIFO against oldest buckets first
        if ($negativeCreditVnd > 0 && $bOver60 > 0) {
            $deduct = min($negativeCreditVnd, $bOver60);
            $bOver60 -= $deduct;
            $negativeCreditVnd -= $deduct;
        }
        if ($negativeCreditVnd > 0 && $b31_60 > 0) {
            $deduct = min($negativeCreditVnd, $b31_60);
            $b31_60 -= $deduct;
            $negativeCreditVnd -= $deduct;
        }
        if ($negativeCreditVnd > 0) {
            $b0_30 -= $negativeCreditVnd;
        }

        return [
            'bucket_0_30' => $b0_30,
            'bucket_31_60' => $b31_60,
            'bucket_over_60' => $bOver60,
            'total_debt' => $b0_30 + $b31_60 + $bOver60,
            'oldest_days' => $oldestDays,
        ];
    }

    /**
     * Exclude Cancelled sales and unconfirmed online orders (channel = 'online' & status = 'Pending') from debt calculations.
     *
     * @template TQuery of \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder
     * @param TQuery $query
     * @return TQuery
     */
    private function applyDebtEligibleSalesFilter($query)
    {
        $query->where('status', '!=', 'Cancelled');

        if (Schema::hasColumn('sales', 'channel')) {
            $query->where(static function ($sub): void {
                $sub->whereNull('channel')
                    ->orWhere('channel', '!=', Sale::CHANNEL_ONLINE)
                    ->orWhere('status', '!=', Sale::STATUS_PENDING);
            });
        }

        return $query;
    }
}
