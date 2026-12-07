<?php

namespace Modules\Sale\Support;

class IncomingBankTransaction
{
    public function __construct(
        public readonly string $provider,
        public readonly string $externalId,
        public readonly ?string $paymentRef,
        public readonly int $amountVnd,
        public readonly ?string $accountNo,
        public readonly ?string $content,
        public readonly array $rawPayload,
    ) {
    }
}
