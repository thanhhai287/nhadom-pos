<?php

namespace Modules\Sale\Support;

use Carbon\CarbonInterface;

class IncomingShipmentWebhook
{
    /** @var array<string, mixed> */
    public readonly array $rawPayload;

    /**
     * @param array<string, mixed> $rawPayload
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $trackingCode,
        public readonly string $status,
        public readonly ?string $providerStatus = null,
        public readonly ?int $shippingFeeVnd = null,
        public readonly ?int $codAmountVnd = null,
        public readonly ?string $reason = null,
        public readonly ?CarbonInterface $occurredAt = null,
        array $rawPayload = [],
    ) {
        $this->rawPayload = (array) SensitiveDataMasker::mask($rawPayload);
    }
}
