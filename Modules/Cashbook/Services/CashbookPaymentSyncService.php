<?php

namespace Modules\Cashbook\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class CashbookPaymentSyncService
{
    public function __construct(
        private readonly CashbookService $cashbookService
    ) {
    }

    public function syncSalePayment(SalePayment $payment): void
    {
        if (!Schema::hasTable('cash_vouchers')) {
            return;
        }

        if ($this->cashbookService->isNonCashSettlementMethod($payment->payment_method)) {
            $this->cashbookService->voidByReference(
                $payment,
                'Phương thức thanh toán không phát sinh dòng tiền thực (' . $payment->payment_method . ')'
            );
            return;
        }

        $attributes = $payment->getAttributes();
        $rawAmountCents = (int) ($attributes['amount'] ?? 0);
        $amountVnd = (int) round($rawAmountCents / 100);
        $sale = $payment->relationLoaded('sale')
            ? $payment->sale
            : Sale::query()->find($payment->sale_id);

        $customer = ($sale && $sale->customer_id)
            ? Customer::query()->find($sale->customer_id)
            : null;

        $typeCode = $payment->cashbookTypeCode;
        if ($typeCode === null) {
            $typeCode = str_starts_with((string) $payment->reference, 'DEBT/')
                ? CashVoucherType::CODE_CUSTOMER_DEBT_COLLECTION
                : CashVoucherType::CODE_SALE_RECEIPT;
        }

        $rawDate = $attributes['date'] ?? null;
        $shiftId = $payment->cashbookShiftId ?? $sale?->cash_shift_id;
        $defaultNote = $typeCode === CashVoucherType::CODE_CUSTOMER_DEBT_COLLECTION
            ? 'Thu công nợ khách hàng theo đơn ' . ($sale?->reference ?? $payment->reference)
            : 'Thu tiền bán hàng đơn ' . ($sale?->reference ?? $payment->reference);

        $payload = [
            'amount' => $amountVnd,
            'payment_method' => $payment->payment_method,
            'type_code' => $typeCode,
            'counterparty' => $customer,
            'voucher_date' => $rawDate ?: now(),
            // Người thu tiền là người đang đăng nhập ghi nhận khoản thanh toán (POS: chính thu ngân bán đơn;
            // trang thanh toán / thu nợ: người thu). Chạy từ console/webhook thì lấy người bán của đơn.
            'user_id' => auth()->id() ?? $sale?->user_id,
            'cash_shift_id' => $shiftId,
            'note' => !empty($payment->note) ? (string) $payment->note : $defaultNote,
        ];

        if ($payment->cashbookAccountId !== null) {
            $payload['cash_account_id'] = $payment->cashbookAccountId;
        }

        $this->cashbookService->syncByReference($payment, CashVoucher::KIND_RECEIPT, $payload);
    }

    public function deleteSalePayment(SalePayment $payment): void
    {
        $this->cashbookService->voidByReference(
            $payment,
            'Xóa thanh toán đơn bán ' . $payment->reference
        );
    }

    public function handleSaleDeleting(Sale $sale): void
    {
        $reason = 'Xóa đơn bán hàng ' . $sale->reference;
        foreach ($sale->salePayments()->get() as $payment) {
            $this->cashbookService->voidByReference($payment, $reason);
        }
        $this->cashbookService->voidByReference($sale, $reason);
    }

    public function syncPurchasePayment(PurchasePayment $payment): void
    {
        if (!Schema::hasTable('cash_vouchers')) {
            return;
        }

        $attributes = $payment->getAttributes();
        $rawAmountCents = (int) ($attributes['amount'] ?? 0);
        $amountVnd = (int) round($rawAmountCents / 100);
        $purchase = $payment->relationLoaded('purchase')
            ? $payment->purchase
            : Purchase::query()->find($payment->purchase_id);

        $supplier = ($purchase && $purchase->supplier_id)
            ? Supplier::query()->find($purchase->supplier_id)
            : null;

        $typeCode = $payment->cashbookTypeCode;
        if ($typeCode === null) {
            $typeCode = str_starts_with((string) $payment->reference, 'DEBT/')
                ? CashVoucherType::CODE_SUPPLIER_DEBT_PAYMENT
                : CashVoucherType::CODE_PURCHASE_PAYMENT;
        }

        $rawDate = $attributes['date'] ?? null;
        $defaultNote = $typeCode === CashVoucherType::CODE_SUPPLIER_DEBT_PAYMENT
            ? 'Chi trả nợ nhà cung cấp phiếu ' . ($purchase?->reference ?? $payment->reference)
            : 'Chi thanh toán nhập hàng phiếu ' . ($purchase?->reference ?? $payment->reference);

        $payload = [
            'amount' => $amountVnd,
            'payment_method' => $payment->payment_method,
            'type_code' => $typeCode,
            'counterparty' => $supplier,
            'voucher_date' => $rawDate ?: now(),
            'user_id' => auth()->id(),
            'cash_shift_id' => $payment->cashbookShiftId,
            'note' => !empty($payment->note) ? (string) $payment->note : $defaultNote,
        ];

        if ($payment->cashbookAccountId !== null) {
            $payload['cash_account_id'] = $payment->cashbookAccountId;
        }

        $this->cashbookService->syncByReference($payment, CashVoucher::KIND_PAYMENT, $payload);
    }

    public function deletePurchasePayment(PurchasePayment $payment): void
    {
        $this->cashbookService->voidByReference(
            $payment,
            'Xóa thanh toán phiếu nhập ' . $payment->reference
        );
    }

    public function handlePurchaseDeleting(Purchase $purchase): void
    {
        $reason = 'Xóa phiếu nhập hàng ' . $purchase->reference;
        foreach ($purchase->purchasePayments()->get() as $payment) {
            $this->cashbookService->voidByReference($payment, $reason);
        }
        $this->cashbookService->voidByReference($purchase, $reason);
    }

    public function syncSaleReturnPayment(SaleReturnPayment $payment): void
    {
        if (!Schema::hasTable('cash_vouchers')) {
            return;
        }

        $attributes = $payment->getAttributes();
        $rawAmountCents = (int) ($attributes['amount'] ?? 0);
        $amountVnd = (int) round($rawAmountCents / 100);
        $saleReturn = $payment->relationLoaded('saleReturn')
            ? $payment->saleReturn
            : SaleReturn::query()->find($payment->sale_return_id);

        $customer = ($saleReturn && $saleReturn->customer_id)
            ? Customer::query()->find($saleReturn->customer_id)
            : null;

        $rawDate = $attributes['date'] ?? null;

        $this->cashbookService->syncByReference($payment, CashVoucher::KIND_PAYMENT, [
            'amount' => $amountVnd,
            'payment_method' => $payment->payment_method,
            'type_code' => CashVoucherType::CODE_CUSTOMER_REFUND,
            'counterparty' => $customer,
            'voucher_date' => $rawDate ?: now(),
            'user_id' => auth()->id() ?? $saleReturn?->user_id,
            'cash_shift_id' => $saleReturn?->cash_shift_id,
            'note' => !empty($payment->note)
                ? (string) $payment->note
                : ('Chi hoàn tiền khách trả hàng ' . ($saleReturn?->reference ?? $payment->reference)),
        ]);
    }

    public function deleteSaleReturnPayment(SaleReturnPayment $payment): void
    {
        $this->cashbookService->voidByReference(
            $payment,
            'Xóa thanh toán hoàn trả hàng ' . $payment->reference
        );
    }

    public function handleSaleReturnDeleting(SaleReturn $saleReturn): void
    {
        $reason = 'Xóa phiếu trả hàng bán ' . $saleReturn->reference;
        foreach ($saleReturn->saleReturnPayments()->get() as $payment) {
            $this->cashbookService->voidByReference($payment, $reason);
        }
        $this->cashbookService->voidByReference($saleReturn, $reason);
    }

    public function syncPurchaseReturnPayment(PurchaseReturnPayment $payment): void
    {
        if (!Schema::hasTable('cash_vouchers')) {
            return;
        }

        $attributes = $payment->getAttributes();
        $rawAmountCents = (int) ($attributes['amount'] ?? 0);
        $amountVnd = (int) round($rawAmountCents / 100);
        $purchaseReturn = $payment->relationLoaded('purchaseReturn')
            ? $payment->purchaseReturn
            : PurchaseReturn::query()->find($payment->purchase_return_id);

        $supplier = ($purchaseReturn && $purchaseReturn->supplier_id)
            ? Supplier::query()->find($purchaseReturn->supplier_id)
            : null;

        $rawDate = $attributes['date'] ?? null;

        $this->cashbookService->syncByReference($payment, CashVoucher::KIND_RECEIPT, [
            'amount' => $amountVnd,
            'payment_method' => $payment->payment_method,
            'type_code' => CashVoucherType::CODE_SUPPLIER_REFUND,
            'counterparty' => $supplier,
            'voucher_date' => $rawDate ?: now(),
            'user_id' => auth()->id(),
            'cash_shift_id' => null,
            'note' => !empty($payment->note)
                ? (string) $payment->note
                : ('Thu hoàn tiền trả hàng NCC ' . ($purchaseReturn?->reference ?? $payment->reference)),
        ]);
    }

    public function deletePurchaseReturnPayment(PurchaseReturnPayment $payment): void
    {
        $this->cashbookService->voidByReference(
            $payment,
            'Xóa phiếu thu hoàn tiền NCC ' . $payment->reference
        );
    }

    public function handlePurchaseReturnDeleting(PurchaseReturn $purchaseReturn): void
    {
        $reason = 'Xóa phiếu trả hàng nhập ' . $purchaseReturn->reference;
        foreach ($purchaseReturn->purchaseReturnPayments()->get() as $payment) {
            $this->cashbookService->voidByReference($payment, $reason);
        }
        $this->cashbookService->voidByReference($purchaseReturn, $reason);
    }
}
