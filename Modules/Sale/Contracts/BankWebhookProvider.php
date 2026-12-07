<?php

namespace Modules\Sale\Contracts;

use Illuminate\Http\Request;
use Modules\Sale\Support\IncomingBankTransaction;

interface BankWebhookProvider
{
    public function name(): string;

    public function verifySignature(Request $request): bool;

    public function parseTransaction(Request $request): IncomingBankTransaction;
}
