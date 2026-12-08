<?php

namespace Modules\Sale\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Services\EInvoiceService;
use Throwable;

class IssueEInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 180];

    public function __construct(
        public readonly int $saleId
    ) {
    }

    public function handle(EInvoiceService $eInvoiceService): void
    {
        try {
            $outcome = $eInvoiceService->issueForSale($this->saleId);
        } catch (Throwable $e) {
            // Auto-issue is dispatched from POS checkout / offline sync. With QUEUE_CONNECTION=sync it runs
            // inside that request, and the sale is already committed: an e-invoice failure must never turn the
            // checkout response into an error (the invoice can be re-issued from the e-invoice screen).
            if ($this->job === null || $this->job instanceof SyncJob) {
                Log::error('Tự động phát hành HĐĐT thất bại', [
                    'sale_id' => $this->saleId,
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                ]);

                return;
            }

            throw $e;
        }

        if ($outcome['in_progress'] ?? false) {
            return;
        }

        if (
            $outcome['invoice']->status === EInvoice::STATUS_FAILED
            && $outcome['retryable']
            && $this->attempts() < $this->tries
        ) {
            $attemptIndex = max(0, $this->attempts() - 1);
            $delaySeconds = $this->backoff[$attemptIndex] ?? 180;
            $this->release($delaySeconds);
        }
    }
}
