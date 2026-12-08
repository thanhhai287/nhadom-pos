<?php

namespace Modules\Sale\Contracts;

use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Support\EInvoiceProviderResult;

interface EInvoiceProvider
{
    /**
     * @param string|null $idempotencyKey key of the EInvoice row being issued (re-issues use a "-vN" suffix);
     *                                    null falls back to the sale-based default key.
     */
    public function issue(Sale $sale, ?string $idempotencyKey = null): EInvoiceProviderResult;

    public function cancel(EInvoice $invoice, string $reason): EInvoiceProviderResult;

    public function replace(EInvoice $invoice, Sale $newSale): EInvoiceProviderResult;

    public function lookup(EInvoice $invoice): EInvoiceProviderResult;

    public function status(EInvoice $invoice): EInvoiceProviderResult;
}
