<?php

namespace Modules\Sale\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sale\Contracts\EInvoiceProvider;
use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Support\SensitiveDataMasker;

class EInvoiceService
{
    public const ISSUE_MODES = [
        'manual' => 'Thủ công (Phát hành từng đơn theo yêu cầu)',
        'auto_on_checkout' => 'Tự động phát hành ngay sau khi thanh toán',
        'batch_eod' => 'Phát hành hàng loạt cuối ngày',
    ];

    public function __construct(
        private readonly EInvoiceProvider $provider
    ) {
    }

    /**
     * A claim older than this is considered abandoned (crashed worker) and may be re-claimed. Re-claiming
     * reuses the same row and therefore the same idempotency key, so the provider de-duplicates.
     */
    public const ISSUING_CLAIM_TTL_MINUTES = 10;

    /**
     * Issue an e-invoice for a sale idempotently.
     * - If the sale already has an 'issued' e-invoice, returns it without calling the provider.
     * - Before calling the provider the invoice row is atomically claimed (status 'issuing') under the sale
     *   row lock, so concurrent requests/jobs never call the provider twice for the same sale; a concurrent
     *   caller gets `in_progress = true` back instead.
     * - The provider receives the row's idempotency key (including the "-vN" suffix of a re-issue).
     *
     * @return array{invoice: EInvoice, retryable: bool, skipped_idempotent: bool, in_progress: bool}
     */
    public function issueForSale(Sale|int $saleOrId): array
    {
        $saleId = $saleOrId instanceof Sale ? (int) $saleOrId->id : (int) $saleOrId;

        $prep = DB::transaction(function () use ($saleId): array {
            $lockedSale = Sale::query()->whereKey($saleId)->lockForUpdate()->firstOrFail();

            if ($lockedSale->status !== 'Completed') {
                throw ValidationException::withMessages([
                    'sale' => ['Chỉ được phát hành hóa đơn điện tử cho đơn bán hàng đã hoàn tất (Completed).'],
                ]);
            }

            /** @var EInvoice|null $existingIssued */
            $existingIssued = EInvoice::query()
                ->where('sale_id', $lockedSale->id)
                ->where('status', EInvoice::STATUS_ISSUED)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($existingIssued !== null) {
                return [
                    'state' => 'already_issued',
                    'invoice' => $existingIssued,
                    'sale' => $lockedSale,
                ];
            }

            /** @var EInvoice|null $inFlight */
            $inFlight = EInvoice::query()
                ->where('sale_id', $lockedSale->id)
                ->where('status', EInvoice::STATUS_ISSUING)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            $claimIsFresh = $inFlight !== null
                && $inFlight->updated_at !== null
                && $inFlight->updated_at->greaterThan(now()->subMinutes(self::ISSUING_CLAIM_TTL_MINUTES));

            if ($claimIsFresh) {
                return [
                    'state' => 'in_progress',
                    'invoice' => $inFlight,
                    'sale' => $lockedSale,
                ];
            }

            $buyer = $this->resolveBuyerForSale($lockedSale);
            $providerName = trim((string) config('services.einvoice.provider', 'configurable_http')) ?: 'configurable_http';

            /** @var EInvoice|null $reusable */
            $reusable = $inFlight ?? EInvoice::query()
                ->where('sale_id', $lockedSale->id)
                ->whereIn('status', [EInvoice::STATUS_PENDING, EInvoice::STATUS_FAILED])
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($reusable !== null) {
                $reusable->update([
                    'provider' => $providerName,
                    'status' => EInvoice::STATUS_ISSUING,
                    'buyer_name' => $buyer['buyer_name'],
                    'buyer_tax_code' => $buyer['buyer_tax_code'],
                    'buyer_address' => $buyer['buyer_address'],
                    'buyer_email' => $buyer['buyer_email'],
                    'error_message' => null,
                ]);
                // Refresh the claim timestamp even when no other attribute changed.
                $reusable->touch();
                $invoice = $reusable->fresh();
            } else {
                $priorCount = EInvoice::query()->where('sale_id', $lockedSale->id)->count();
                $idempotencyKey = $priorCount === 0
                    ? ('einvoice-sale-' . $lockedSale->id)
                    : ('einvoice-sale-' . $lockedSale->id . '-v' . ($priorCount + 1));

                $invoice = EInvoice::create([
                    'sale_id' => $lockedSale->id,
                    'provider' => $providerName,
                    'idempotency_key' => $idempotencyKey,
                    'template_code' => config('services.einvoice.template_code') ?: null,
                    'series' => config('services.einvoice.series') ?: null,
                    'status' => EInvoice::STATUS_ISSUING,
                    'buyer_name' => $buyer['buyer_name'],
                    'buyer_tax_code' => $buyer['buyer_tax_code'],
                    'buyer_address' => $buyer['buyer_address'],
                    'buyer_email' => $buyer['buyer_email'],
                ]);
            }

            return [
                'state' => 'claimed',
                'invoice' => $invoice,
                'sale' => $lockedSale->load('saleDetails'),
            ];
        });

        if ($prep['state'] !== 'claimed') {
            return [
                'invoice' => $prep['invoice'],
                'retryable' => false,
                'skipped_idempotent' => true,
                'in_progress' => $prep['state'] === 'in_progress',
            ];
        }

        /** @var Sale $saleModel */
        $saleModel = $prep['sale'];
        /** @var EInvoice $claimedInvoice */
        $claimedInvoice = $prep['invoice'];

        try {
            $result = $this->provider->issue($saleModel, (string) $claimedInvoice->idempotency_key);
        } catch (\Throwable $e) {
            // Release the claim so the invoice can be retried.
            EInvoice::query()
                ->whereKey($claimedInvoice->id)
                ->where('status', EInvoice::STATUS_ISSUING)
                ->update([
                    'status' => EInvoice::STATUS_FAILED,
                    'error_message' => 'Lỗi hệ thống khi phát hành hóa đơn điện tử: ' . $e->getMessage(),
                    'updated_at' => now(),
                ]);

            throw $e;
        }

        $finalInvoice = DB::transaction(function () use ($saleId, $claimedInvoice, $result): EInvoice {
            Sale::query()->whereKey($saleId)->lockForUpdate()->first();

            $lockedInvoice = EInvoice::query()->whereKey($claimedInvoice->id)->lockForUpdate()->firstOrFail();

            /** @var EInvoice|null $concurrentIssued */
            $concurrentIssued = EInvoice::query()
                ->where('sale_id', $saleId)
                ->where('status', EInvoice::STATUS_ISSUED)
                ->whereKeyNot($lockedInvoice->id)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($concurrentIssued !== null && !$result->success) {
                // Another (re-claimed) attempt already issued this sale's invoice: just release our claim.
                $lockedInvoice->update([
                    'status' => EInvoice::STATUS_FAILED,
                    'error_message' => 'Đơn hàng đã có hóa đơn điện tử khác được phát hành.',
                ]);

                return $concurrentIssued;
            }

            if ($result->success) {
                $lockedInvoice->update([
                    'provider' => $result->provider,
                    'template_code' => $result->templateCode ?? $lockedInvoice->template_code,
                    'series' => $result->series ?? $lockedInvoice->series,
                    'number' => $result->number,
                    'lookup_code' => $result->lookupCode,
                    'lookup_url' => $result->lookupUrl,
                    'status' => EInvoice::STATUS_ISSUED,
                    'request_payload' => SensitiveDataMasker::mask($result->requestPayload),
                    'response_payload' => SensitiveDataMasker::mask($result->responsePayload),
                    'error_message' => null,
                    'issued_at' => $result->issuedAt ?? now(),
                ]);
            } else {
                $lockedInvoice->update([
                    'provider' => $result->provider,
                    'template_code' => $result->templateCode ?? $lockedInvoice->template_code,
                    'series' => $result->series ?? $lockedInvoice->series,
                    'status' => EInvoice::STATUS_FAILED,
                    'request_payload' => SensitiveDataMasker::mask($result->requestPayload),
                    'response_payload' => SensitiveDataMasker::mask($result->responsePayload),
                    'error_message' => $result->errorMessage ?: 'Phát hành hóa đơn điện tử không thành công.',
                ]);
            }

            return $lockedInvoice->fresh();
        });

        return [
            'invoice' => $finalInvoice,
            'retryable' => !$result->success && $result->retryable,
            'skipped_idempotent' => false,
            'in_progress' => false,
        ];
    }

    /**
     * Convenience wrapper returning the persisted EInvoice model directly.
     */
    public function issue(Sale|int $saleOrId): EInvoice
    {
        return $this->issueForSale($saleOrId)['invoice'];
    }

    /**
     * Cancel an issued e-invoice via configured provider.
     */
    public function cancelInvoice(EInvoice $invoice, string $reason): EInvoice
    {
        if ($invoice->status !== EInvoice::STATUS_ISSUED) {
            throw ValidationException::withMessages([
                'einvoice' => ['Chỉ có thể hủy hóa đơn điện tử đang ở trạng thái Đã phát hành.'],
            ]);
        }

        $result = $this->provider->cancel($invoice, $reason);

        return DB::transaction(function () use ($invoice, $result): EInvoice {
            $locked = EInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($result->success) {
                $locked->update([
                    'status' => EInvoice::STATUS_CANCELLED,
                    'request_payload' => SensitiveDataMasker::mask($result->requestPayload),
                    'response_payload' => SensitiveDataMasker::mask($result->responsePayload),
                    'error_message' => null,
                ]);
            } else {
                $locked->update([
                    'request_payload' => SensitiveDataMasker::mask($result->requestPayload),
                    'response_payload' => SensitiveDataMasker::mask($result->responsePayload),
                    'error_message' => $result->errorMessage,
                ]);
            }

            return $locked->fresh();
        });
    }

    /**
     * Batch issue e-invoices for all Completed sales on a given date that lack an 'issued' e-invoice.
     *
     * @return array{date: string, total_candidates: int, issued: int, failed: int, skipped: int}
     */
    public function batchIssueForDate(?string $date = null): array
    {
        $targetDay = $date !== null && trim($date) !== ''
            ? Carbon::parse($date)
            : now();

        $start = $targetDay->copy()->startOfDay();
        $end = $targetDay->copy()->endOfDay();

        $candidateSales = Sale::query()
            ->where('status', 'Completed')
            ->whereBetween('date', [$start, $end])
            ->whereDoesntHave('eInvoices', function ($q) {
                $q->where('status', EInvoice::STATUS_ISSUED);
            })
            ->orderBy('id')
            ->get(['id']);

        $issued = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($candidateSales as $sale) {
            $outcome = $this->issueForSale((int) $sale->id);
            if ($outcome['skipped_idempotent']) {
                $skipped++;
            } elseif ($outcome['invoice']->status === EInvoice::STATUS_ISSUED) {
                $issued++;
            } else {
                $failed++;
            }
        }

        return [
            'date' => $targetDay->format('Y-m-d'),
            'total_candidates' => $candidateSales->count(),
            'issued' => $issued,
            'failed' => $failed,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return array{buyer_name: string, buyer_tax_code: string|null, buyer_address: string|null, buyer_email: string|null}
     */
    public function resolveBuyerForSale(Sale $sale): array
    {
        $companyName = isset($sale->buyer_company_name) ? trim((string) $sale->buyer_company_name) : '';
        $taxCode = isset($sale->buyer_tax_code) && trim((string) $sale->buyer_tax_code) !== ''
            ? trim((string) $sale->buyer_tax_code)
            : null;
        $address = isset($sale->buyer_company_address) && trim((string) $sale->buyer_company_address) !== ''
            ? trim((string) $sale->buyer_company_address)
            : null;
        $email = isset($sale->buyer_email) && trim((string) $sale->buyer_email) !== ''
            ? trim((string) $sale->buyer_email)
            : null;

        if ($companyName !== '') {
            $buyerName = $companyName;
        } elseif ($taxCode !== null && (int) $sale->customer_id > 1 && trim((string) $sale->customer_name) !== '') {
            $buyerName = trim((string) $sale->customer_name);
        } else {
            $buyerName = EInvoice::DEFAULT_BUYER_NAME;
        }

        return [
            'buyer_name' => $buyerName,
            'buyer_tax_code' => $taxCode,
            'buyer_address' => $address,
            'buyer_email' => $email,
        ];
    }
}
