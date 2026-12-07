<?php

namespace Modules\Sale\Contracts;

use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Support\EInvoiceProviderResult;

interface EInvoiceProvider
{
    public function issue(Sale $sale): EInvoiceProviderResult;

    public function cancel(EInvoice $invoice, string $reason): EInvoiceProviderResult;

    public function replace(EInvoice $invoice, Sale $newSale): EInvoiceProviderResult;

    public function lookup(EInvoice $invoice): EInvoiceProviderResult;

    public function status(EInvoice $invoice): EInvoiceProviderResult;
}
