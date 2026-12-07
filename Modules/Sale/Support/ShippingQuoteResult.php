<?php

namespace Modules\Sale\Support;

class ShippingQuoteResult
{
    /**
     * @param array<string, mixed> $requestPayload
     * @param array<string, mixed> $responsePayload
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $provider,
        public readonly int $shippingFeeVnd = 0,
        public readonly ?string $serviceName = null,
        public readonly ?string $expectedDeliveryTime = null,
        public readonly array $requestPayload = [],
        public readonly array $responsePayload = [],
        public readonly ?string $errorMessage = null,
    ) {
    }

    /**
     * @param array<string, mixed> $requestPayload
     * @param array<string, mixed> $responsePayload
     */
    public static function ok(
        string $provider,
        int $shippingFeeVnd,
        ?string $serviceName = null,
        ?string $expectedDeliveryTime = null,
        array $requestPayload = [],
        array $responsePayload = []
    ): self {
        return new self(
            success: true,
            provider: $provider,
            shippingFeeVnd: max(0, $shippingFeeVnd),
            serviceName: $serviceName,
            expectedDeliveryTime: $expectedDeliveryTime,
            requestPayload: (array) SensitiveDataMasker::mask($requestPayload),
            responsePayload: (array) SensitiveDataMasker::mask($responsePayload),
            errorMessage: null,
        );
    }

    /**
     * @param array<string, mixed> $requestPayload
     * @param array<string, mixed> $responsePayload
     */
    public static function failed(
        string $provider,
        string $errorMessage,
        array $requestPayload = [],
        array $responsePayload = []
    ): self {
        return new self(
            success: false,
            provider: $provider,
            shippingFeeVnd: 0,
            serviceName: null,
            expectedDeliveryTime: null,
            requestPayload: (array) SensitiveDataMasker::mask($requestPayload),
            responsePayload: (array) SensitiveDataMasker::mask($responsePayload),
            errorMessage: $errorMessage,
        );
    }
}
