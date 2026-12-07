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
        $existing = BankTransaction::query()->where('external_id', $incoming->externalId)->first();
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

                /** @var Sale|null $sale */
                $sale = Sale::query()
                    ->where('payment_ref', $incoming->paymentRef)
                    ->lockForUpdate()
                    ->first();

                if ($sale === null) {
                    return [
                        'duplicate' => false,
                        'matched' => false,
                        'transaction' => $transaction,
                        'sale' => null,
                    ];
                }

                $matched = $this->tryReconcileSaleWithTransaction($sale, $transaction, $incoming->amountVnd);

                return [
                    'duplicate' => false,
                    'matched' => $matched,
                    'transaction' => $transaction->fresh(),
                    'sale' => $sale->fresh(),
                ];
            });
        } catch (QueryException $e) {
            $existingAfterRace = BankTransaction::query()->where('external_id', $incoming->externalId)->first();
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

    private function tryReconcileSaleWithTransaction(Sale $sale, BankTransaction $transaction, int $receivedVnd): bool
    {
        $dueVnd = (int) round($sale->due_amount);

        // Case 1: Order still owes due_amount -> must match exact due_amount
        if ($dueVnd > 0) {
            if ($receivedVnd !== $dueVnd) {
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

            $newPaidVnd = (int) round($sale->paid_amount) + $receivedVnd;
            $nextPaymentMethod = $sale->payment_method === 'Credit'
                ? 'Bank Transfer'
                : ($sale->payment_method === 'Bank Transfer' ? 'Bank Transfer' : 'Multiple');

            $sale->update([
                'paid_amount' => $newPaidVnd * 100,
                'due_amount' => 0,
                'payment_status' => 'Paid',
                'payment_method' => $nextPaymentMethod,
                'bank_confirmed_at' => $now,
            ]);

            $transaction->update([
                'matched_sale_id' => $sale->id,
                'processed_at' => $now,
            ]);

            return true;
        }

        // Case 2: Order already recorded Bank Transfer payment at POS, awaiting bank webhook confirmation
        if ($sale->bank_confirmed_at === null) {
            $rawBankSumCents = (int) $sale->salePayments()
                ->where('payment_method', 'Bank Transfer')
                ->sum('amount');
            $expectedBankVnd = (int) round($rawBankSumCents / 100);

            if ($expectedBankVnd > 0 && $receivedVnd === $expectedBankVnd) {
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
        }

        return false;
    }
}
