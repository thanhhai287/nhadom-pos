<?php

namespace Modules\Sale\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Contracts\BankWebhookProvider;
use Modules\Sale\Entities\BankTransaction;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Services\Webhooks\HmacBankWebhookAdapter;
use Modules\Sale\Support\IncomingBankTransaction;

class BankReconciliationService
{
    public function resolveProvider(string $providerName): ?BankWebhookProvider
    {
        $normalized = strtolower(trim($providerName));
        $providersConfig = config('services.bank_webhook.providers', []);

        if (!is_array($providersConfig) || !array_key_exists($normalized, $providersConfig)) {
            return null;
        }

        $cfg = $providersConfig[$normalized];

        return new HmacBankWebhookAdapter(
            providerName: $normalized,
            hmacSecret: isset($cfg['secret']) ? (string) $cfg['secret'] : null,
            apiKey: isset($cfg['api_key']) ? (string) $cfg['api_key'] : null,
        );
    }

    /**
     * Record incoming bank webhook transaction idempotently and reconcile matching sale if amount matches accurately.
     *
     * @return array{duplicate: bool, matched: bool, transaction: BankTransaction, sale: ?Sale}
     */
    public function process(IncomingBankTransaction $incoming): array
    {
        $existing = BankTransaction::query()
            ->where('provider', $incoming->provider)
            ->where('external_id', $incoming->externalId)
            ->first();
        if ($existing !== null) {
            return [
                'duplicate' => true,
                'matched' => $existing->matched_sale_id !== null,
                'transaction' => $existing,
                'sale' => $existing->matchedSale,
            ];
        }

        try {
            return DB::transaction(function () use ($incoming) {
                $existingInTx = BankTransaction::query()
                    ->where('provider', $incoming->provider)
                    ->where('external_id', $incoming->externalId)
                    ->lockForUpdate()
                    ->first();

                if ($existingInTx !== null) {
                    return [
                        'duplicate' => true,
                        'matched' => $existingInTx->matched_sale_id !== null,
                        'transaction' => $existingInTx,
                        'sale' => $existingInTx->matchedSale,
                    ];
                }

                $transaction = BankTransaction::create([
                    'provider' => $incoming->provider,
                    'external_id' => $incoming->externalId,
                    'payment_ref' => $incoming->paymentRef,
                    'amount' => $incoming->amountVnd * 100,
                    'account_no' => $incoming->accountNo,
                    'content' => $incoming->content,
                    'matched_sale_id' => null,
                    'payload' => $incoming->rawPayload,
                    'processed_at' => null,
                ]);

                if ($incoming->paymentRef === null || $incoming->paymentRef === '') {
                    return [
                        'duplicate' => false,
                        'matched' => false,
                        'transaction' => $transaction,
                        'sale' => null,
                    ];
                }

                foreach ($this->lockCandidateSalesForRef($incoming->paymentRef) as $candidate) {
                    if ($this->tryReconcileSaleWithTransaction($candidate, $transaction, $incoming->amountVnd)) {
                        return [
                            'duplicate' => false,
                            'matched' => true,
                            'transaction' => $transaction->fresh(),
                            'sale' => $candidate->fresh(),
                        ];
                    }
                }

                return [
                    'duplicate' => false,
                    'matched' => false,
                    'transaction' => $transaction->fresh(),
                    'sale' => null,
                ];
            });
        } catch (QueryException $e) {
            $existingAfterRace = BankTransaction::query()
                ->where('provider', $incoming->provider)
                ->where('external_id', $incoming->externalId)
                ->first();
            if ($existingAfterRace !== null) {
                return [
                    'duplicate' => true,
                    'matched' => $existingAfterRace->matched_sale_id !== null,
                    'transaction' => $existingAfterRace,
                    'sale' => $existingAfterRace->matchedSale,
                ];
            }

            throw $e;
        }
    }

    /**
     * Link a newly created POS Sale to any pre-arrived unmatched BankTransaction with exact expected amount.
     */
    public function reconcilePreArrivedForSale(Sale $sale, int $expectedBankTransferVnd): void
    {
        if (!$sale->payment_ref) {
            return;
        }

        $targetAmountVnd = $expectedBankTransferVnd > 0
            ? $expectedBankTransferVnd
            : (int) round($sale->due_amount);

        if ($targetAmountVnd <= 0) {
            return;
        }

        $unmatchedTx = BankTransaction::query()
            ->where('payment_ref', $sale->payment_ref)
            ->whereNull('matched_sale_id')
            ->where('amount', $targetAmountVnd * 100)
            ->lockForUpdate()
            ->first();

        if ($unmatchedTx === null) {
            return;
        }

        $this->tryReconcileSaleWithTransaction($sale, $unmatchedTx, $targetAmountVnd);
    }

    /**
     * Sales sharing a payment_ref (the ref is only ND + 8 chars of client_uuid, so collisions are possible),
     * newest first, excluding cancelled orders. Rows are locked for update.
     *
     * @return \Illuminate\Support\Collection<int, Sale>
     */
    private function lockCandidateSalesForRef(string $paymentRef)
    {
        return Sale::query()
            ->where('payment_ref', $paymentRef)
            ->where(static function ($q): void {
                $q->whereNull('status')->orWhere('status', '!=', Sale::STATUS_CANCELLED);
            })
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Match an incoming bank transfer against a sale.
     *
     * Order matters: a sale paid partly by bank transfer at the POS and partly on credit has BOTH a pending
     * POS "Bank Transfer" SalePayment (awaiting confirmation) AND an outstanding due (customer debt). The
     * incoming transfer must first be used to CONFIRM the already-recorded POS transfer; only otherwise is
     * it treated as a new payment of the outstanding due. A new payment is only recorded when it equals the
     * outstanding due exactly, so it can never exceed what the customer owes.
     */
    private function tryReconcileSaleWithTransaction(Sale $sale, BankTransaction $transaction, int $receivedVnd): bool
    {
        if ($receivedVnd <= 0) {
            return false;
        }

        // POS-recorded bank transfer payments that still await webhook confirmation
        // (payments recorded by this webhook itself carry a "BANK/" reference and are excluded).
        $pendingPosBankVnd = 0;
        if ($sale->bank_confirmed_at === null) {
            $rawBankSumCents = (int) SalePayment::query()
                ->where('sale_id', $sale->id)
                ->where('payment_method', 'Bank Transfer')
                ->where('reference', 'not like', 'BANK/%')
                ->sum('amount');
            $pendingPosBankVnd = (int) round($rawBankSumCents / 100);
        }

        // Case A: confirm the bank transfer already recorded at the POS (no new payment, debt untouched).
        if ($pendingPosBankVnd > 0 && $receivedVnd === $pendingPosBankVnd) {
            $now = now();
            $sale->update([
                'bank_confirmed_at' => $now,
            ]);
            $transaction->update([
                'matched_sale_id' => $sale->id,
                'processed_at' => $now,
            ]);

            return true;
        }

        // Case B: the transfer pays the outstanding due exactly -> record a new payment.
        $dueCents = (int) $sale->getRawOriginal('due_amount');
        $dueVnd = (int) round($dueCents / 100);
        if ($dueVnd <= 0 || $receivedVnd !== $dueVnd) {
            return false;
        }

        $now = now();
        SalePayment::create([
            'date' => $now->format('Y-m-d H:i:s'),
            'reference' => 'BANK/' . $transaction->external_id,
            'amount' => $receivedVnd,
            'sale_id' => $sale->id,
            'payment_method' => 'Bank Transfer',
            'note' => 'Tự động xác nhận qua webhook (' . $transaction->provider . ')',
        ]);

        $newPaidCents = (int) $sale->getRawOriginal('paid_amount') + ($receivedVnd * 100);
        $newDueCents = max(0, $dueCents - ($receivedVnd * 100));
        $nextPaymentMethod = $sale->payment_method === 'Credit'
            ? 'Bank Transfer'
            : ($sale->payment_method === 'Bank Transfer' ? 'Bank Transfer' : 'Multiple');

        $saleUpdate = [
            'paid_amount' => $newPaidCents,
            'due_amount' => $newDueCents,
            'payment_status' => $newDueCents === 0 ? 'Paid' : 'Partial',
            'payment_method' => $nextPaymentMethod,
        ];
        // Only flag the sale as bank-confirmed when no POS transfer is still waiting for its own confirmation;
        // otherwise that pending transfer would be marked as received without any matching bank transaction.
        if ($pendingPosBankVnd === 0) {
            $saleUpdate['bank_confirmed_at'] = $now;
        }
        $sale->update($saleUpdate);

        $transaction->update([
            'matched_sale_id' => $sale->id,
            'processed_at' => $now,
        ]);

        return true;
    }
}
