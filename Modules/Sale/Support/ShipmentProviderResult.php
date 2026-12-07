<?php

namespace Modules\Sale\Support;

class ShipmentProviderResult
{
    /**
     * @param array<string, mixed> $requestPayload
     * @param array<string, mixed> $responsePayload
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $provider,
        public readonly string $status,
        public readonly ?string $trackingCode = null,
        public readonly ?int $shippingFeeVnd = null,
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
        string $status,
        ?string $trackingCode = null,
        ?int $shippingFeeVnd = null,
        ?string $expectedDeliveryTime = null,
        array $requestPayload = [],
        array $responsePayload = []
    ): self {
        return new self(
            success: true,
            provider: $provider,
            status: $status,
            trackingCode: $trackingCode,
            shippingFeeVnd: $shippingFeeVnd !== null ? max(0, $shippingFeeVnd) : null,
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
        string $status = 'pending',
        array $requestPayload = [],
        array $responsePayload = []
    ): self {
        return new self(
            success: false,
            provider: $provider,
            status: $status,
            trackingCode: null,
            shippingFeeVnd: null,
            expectedDeliveryTime: null,
            requestPayload: (array) SensitiveDataMasker::mask($requestPayload),
            responsePayload: (array) SensitiveDataMasker::mask($responsePayload),
            errorMessage: $errorMessage,
        );
    }
}
