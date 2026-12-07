<?php

namespace Modules\Sale\Support;

use Carbon\CarbonInterface;

class EInvoiceProviderResult
{
    /**
     * @param array<string, mixed> $requestPayload
     * @param array<string, mixed> $responsePayload
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $provider,
        public readonly string $status,
        public readonly ?string $templateCode = null,
        public readonly ?string $series = null,
        public readonly ?string $number = null,
        public readonly ?string $lookupCode = null,
        public readonly ?string $lookupUrl = null,
        public readonly ?CarbonInterface $issuedAt = null,
        public readonly array $requestPayload = [],
        public readonly array $responsePayload = [],
        public readonly ?string $errorMessage = null,
        public readonly bool $retryable = false,
    ) {
    }

    /**
     * @param array<string, mixed> $requestPayload
     * @param array<string, mixed> $responsePayload
     */
    public static function issued(
        string $provider,
        ?string $templateCode,
        ?string $series,
        ?string $number,
        ?string $lookupCode,
        ?string $lookupUrl,
        ?CarbonInterface $issuedAt,
        array $requestPayload = [],
        array $responsePayload = []
    ): self {
        return new self(
            success: true,
            provider: $provider,
            status: 'issued',
            templateCode: $templateCode,
            series: $series,
            number: $number,
            lookupCode: $lookupCode,
            lookupUrl: $lookupUrl,
            issuedAt: $issuedAt ?? now(),
            requestPayload: (array) SensitiveDataMasker::mask($requestPayload),
            responsePayload: (array) SensitiveDataMasker::mask($responsePayload),
            errorMessage: null,
            retryable: false,
        );
    }

    /**
     * @param array<string, mixed> $requestPayload
     * @param array<string, mixed> $responsePayload
     */
    public static function failed(
        string $provider,
        string $errorMessage,
        bool $retryable = false,
        array $requestPayload = [],
        array $responsePayload = [],
        ?string $templateCode = null,
        ?string $series = null,
    ): self {
        return new self(
            success: false,
            provider: $provider,
            status: 'failed',
            templateCode: $templateCode,
            series: $series,
            requestPayload: (array) SensitiveDataMasker::mask($requestPayload),
            responsePayload: (array) SensitiveDataMasker::mask($responsePayload),
            errorMessage: $errorMessage,
            retryable: $retryable,
        );
    }
}
