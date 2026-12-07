<?php

namespace Modules\Sale\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Services\EInvoiceService;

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
        $outcome = $eInvoiceService->issueForSale($this->saleId);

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
