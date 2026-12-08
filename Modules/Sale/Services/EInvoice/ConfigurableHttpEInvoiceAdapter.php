<?php

namespace Modules\Sale\Services\EInvoice;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Sale\Contracts\EInvoiceProvider;
use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Support\EInvoiceProviderResult;
use Modules\Sale\Support\SensitiveDataMasker;
use Modules\Setting\Entities\Setting;

class ConfigurableHttpEInvoiceAdapter implements EInvoiceProvider
{
    public const UNCONFIGURED_MESSAGE = 'Chưa cấu hình tài khoản nhà cung cấp HĐĐT';

    public function issue(Sale $sale, ?string $idempotencyKey = null): EInvoiceProviderResult
    {
        $cfg = $this->resolveConfig();
        $sale->loadMissing('saleDetails');

        $buyer = $this->resolveBuyerMetadata($sale);
        $idempotencyKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? trim($idempotencyKey)
            : $this->buildIdempotencyKey($sale);

        $items = [];
        foreach ($sale->saleDetails as $idx => $detail) {
            $items[] = [
                'line_no' => $idx + 1,
                'code' => (string) ($detail->product_code ?? ''),
                'name' => (string) $detail->product_name,
                'unit' => (string) ($detail->unit_name ?: 'Cái'),
                'quantity' => (int) $detail->quantity,
                'unit_price' => (int) round((float) $detail->unit_price),
                'discount_amount' => (int) round((float) ($detail->line_discount_amount ?? 0)),
                'sub_total' => (int) round((float) $detail->sub_total),
                'is_gift' => (bool) ($detail->is_gift ?? false),
            ];
        }

        $setting = Schema::hasTable('settings') ? Setting::without(['currency'])->first() : null;

        $body = [
            'idempotency_key' => $idempotencyKey,
            'template_code' => $cfg['template_code'],
            'series' => $cfg['series'],
            'seller' => [
                'name' => (string) ($setting?->company_name ?? ''),
                'tax_code' => $setting?->tax_code ?? null,
                'address' => (string) ($setting?->company_address ?? ''),
                'phone' => (string) ($setting?->company_phone ?? ''),
            ],
            'buyer' => $buyer,
            'invoice' => [
                'reference' => (string) $sale->reference,
                'issue_date' => Carbon::parse($sale->date)->format('Y-m-d H:i:s'),
                'currency' => 'VND',
                'discount_amount' => (int) round((float) $sale->discount_amount),
                'total_amount' => (int) round((float) $sale->total_amount),
                'payment_method' => (string) ($sale->payment_method ?: 'Cash'),
                'items' => $items,
            ],
        ];

        $headers = $this->buildHeaders($cfg, $idempotencyKey);
        $rawRequestLog = [
            'endpoint' => $cfg['base_url'] !== '' ? (rtrim($cfg['base_url'], '/') . '/invoices/issue') : null,
            'headers' => $headers,
            'body' => $body,
        ];

        if (!$this->isConfigured($cfg)) {
            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: self::UNCONFIGURED_MESSAGE,
                retryable: false,
                requestPayload: $rawRequestLog,
                responsePayload: [],
                templateCode: $cfg['template_code'],
                series: $cfg['series'],
            );
        }

        $url = rtrim($cfg['base_url'], '/') . '/invoices/issue';

        try {
            $response = Http::timeout($cfg['timeout'])
                ->withHeaders($headers)
                ->acceptJson()
                ->post($url, $body);

            return $this->parseIssueResponse($response, $cfg, $rawRequestLog);
        } catch (ConnectionException|\Throwable $e) {
            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: 'Lỗi kết nối máy chủ HĐĐT: ' . $e->getMessage(),
                retryable: true,
                requestPayload: $rawRequestLog,
                responsePayload: ['exception' => get_class($e), 'message' => $e->getMessage()],
                templateCode: $cfg['template_code'],
                series: $cfg['series'],
            );
        }
    }

    public function cancel(EInvoice $invoice, string $reason): EInvoiceProviderResult
    {
        $cfg = $this->resolveConfig();
        $headers = $this->buildHeaders($cfg, $invoice->idempotency_key . '-cancel');
        $body = [
            'invoice_number' => $invoice->number,
            'template_code' => $invoice->template_code ?: $cfg['template_code'],
            'series' => $invoice->series ?: $cfg['series'],
            'lookup_code' => $invoice->lookup_code,
            'reason' => trim($reason),
        ];
        $rawRequestLog = [
            'endpoint' => $cfg['base_url'] !== '' ? (rtrim($cfg['base_url'], '/') . '/invoices/cancel') : null,
            'headers' => $headers,
            'body' => $body,
        ];

        if (!$this->isConfigured($cfg)) {
            return EInvoiceProviderResult::failed($cfg['provider'], self::UNCONFIGURED_MESSAGE, false, $rawRequestLog);
        }

        try {
            $response = Http::timeout($cfg['timeout'])
                ->withHeaders($headers)
                ->acceptJson()
                ->post(rtrim($cfg['base_url'], '/') . '/invoices/cancel', $body);

            $payload = $this->extractJsonOrRaw($response);
            if ($response->successful()) {
                return new EInvoiceProviderResult(
                    success: true,
                    provider: $cfg['provider'],
                    status: EInvoice::STATUS_CANCELLED,
                    templateCode: $invoice->template_code,
                    series: $invoice->series,
                    number: $invoice->number,
                    lookupCode: $invoice->lookup_code,
                    lookupUrl: $invoice->lookup_url,
                    issuedAt: $invoice->issued_at,
                    requestPayload: (array) SensitiveDataMasker::mask($rawRequestLog),
                    responsePayload: (array) SensitiveDataMasker::mask($payload),
                );
            }

            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: $this->extractErrorMessage($response, $payload),
                retryable: $response->serverError(),
                requestPayload: $rawRequestLog,
                responsePayload: $payload,
            );
        } catch (ConnectionException|\Throwable $e) {
            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: 'Lỗi kết nối khi hủy HĐĐT: ' . $e->getMessage(),
                retryable: true,
                requestPayload: $rawRequestLog,
                responsePayload: ['message' => $e->getMessage()],
            );
        }
    }

    public function replace(EInvoice $invoice, Sale $newSale): EInvoiceProviderResult
    {
        $cfg = $this->resolveConfig();
        $headers = $this->buildHeaders($cfg, 'einvoice-sale-' . $newSale->id . '-replace-' . $invoice->id);
        $body = [
            'replaced_invoice_number' => $invoice->number,
            'replaced_lookup_code' => $invoice->lookup_code,
            'new_sale_reference' => $newSale->reference,
            'total_amount' => (int) round((float) $newSale->total_amount),
        ];
        $rawRequestLog = [
            'endpoint' => $cfg['base_url'] !== '' ? (rtrim($cfg['base_url'], '/') . '/invoices/replace') : null,
            'headers' => $headers,
            'body' => $body,
        ];

        if (!$this->isConfigured($cfg)) {
            return EInvoiceProviderResult::failed($cfg['provider'], self::UNCONFIGURED_MESSAGE, false, $rawRequestLog);
        }

        try {
            $response = Http::timeout($cfg['timeout'])
                ->withHeaders($headers)
                ->acceptJson()
                ->post(rtrim($cfg['base_url'], '/') . '/invoices/replace', $body);

            return $this->parseIssueResponse($response, $cfg, $rawRequestLog);
        } catch (ConnectionException|\Throwable $e) {
            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: 'Lỗi kết nối khi thay thế HĐĐT: ' . $e->getMessage(),
                retryable: true,
                requestPayload: $rawRequestLog,
                responsePayload: ['message' => $e->getMessage()],
            );
        }
    }

    public function lookup(EInvoice $invoice): EInvoiceProviderResult
    {
        $cfg = $this->resolveConfig();
        $headers = $this->buildHeaders($cfg, null);
        $query = ['lookup_code' => $invoice->lookup_code, 'number' => $invoice->number];
        $rawRequestLog = [
            'endpoint' => $cfg['base_url'] !== '' ? (rtrim($cfg['base_url'], '/') . '/invoices/lookup') : null,
            'headers' => $headers,
            'query' => $query,
        ];

        if (!$this->isConfigured($cfg)) {
            return EInvoiceProviderResult::failed($cfg['provider'], self::UNCONFIGURED_MESSAGE, false, $rawRequestLog);
        }

        try {
            $response = Http::timeout($cfg['timeout'])
                ->withHeaders($headers)
                ->acceptJson()
                ->get(rtrim($cfg['base_url'], '/') . '/invoices/lookup', $query);

            $payload = $this->extractJsonOrRaw($response);
            if ($response->successful()) {
                return EInvoiceProviderResult::issued(
                    provider: $cfg['provider'],
                    templateCode: (string) ($payload['template_code'] ?? $invoice->template_code ?? ''),
                    series: (string) ($payload['series'] ?? $invoice->series ?? ''),
                    number: (string) ($payload['number'] ?? $invoice->number ?? ''),
                    lookupCode: (string) ($payload['lookup_code'] ?? $invoice->lookup_code ?? ''),
                    lookupUrl: (string) ($payload['lookup_url'] ?? $invoice->lookup_url ?? ''),
                    issuedAt: $invoice->issued_at ?? now(),
                    requestPayload: $rawRequestLog,
                    responsePayload: $payload,
                );
            }

            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: $this->extractErrorMessage($response, $payload),
                retryable: $response->serverError(),
                requestPayload: $rawRequestLog,
                responsePayload: $payload,
            );
        } catch (ConnectionException|\Throwable $e) {
            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: 'Lỗi kết nối khi tra cứu HĐĐT: ' . $e->getMessage(),
                retryable: true,
                requestPayload: $rawRequestLog,
                responsePayload: ['message' => $e->getMessage()],
            );
        }
    }

    public function status(EInvoice $invoice): EInvoiceProviderResult
    {
        $cfg = $this->resolveConfig();
        $headers = $this->buildHeaders($cfg, null);
        $query = [
            'idempotency_key' => $invoice->idempotency_key,
            'lookup_code' => $invoice->lookup_code,
            'number' => $invoice->number,
        ];
        $rawRequestLog = [
            'endpoint' => $cfg['base_url'] !== '' ? (rtrim($cfg['base_url'], '/') . '/invoices/status') : null,
            'headers' => $headers,
            'query' => $query,
        ];

        if (!$this->isConfigured($cfg)) {
            return EInvoiceProviderResult::failed($cfg['provider'], self::UNCONFIGURED_MESSAGE, false, $rawRequestLog);
        }

        try {
            $response = Http::timeout($cfg['timeout'])
                ->withHeaders($headers)
                ->acceptJson()
                ->get(rtrim($cfg['base_url'], '/') . '/invoices/status', $query);

            $payload = $this->extractJsonOrRaw($response);
            if ($response->successful()) {
                $remoteStatus = (string) ($payload['status'] ?? $invoice->status);

                return new EInvoiceProviderResult(
                    success: true,
                    provider: $cfg['provider'],
                    status: $remoteStatus,
                    templateCode: (string) ($payload['template_code'] ?? $invoice->template_code ?? ''),
                    series: (string) ($payload['series'] ?? $invoice->series ?? ''),
                    number: (string) ($payload['number'] ?? $invoice->number ?? ''),
                    lookupCode: (string) ($payload['lookup_code'] ?? $invoice->lookup_code ?? ''),
                    lookupUrl: (string) ($payload['lookup_url'] ?? $invoice->lookup_url ?? ''),
                    issuedAt: $invoice->issued_at,
                    requestPayload: (array) SensitiveDataMasker::mask($rawRequestLog),
                    responsePayload: (array) SensitiveDataMasker::mask($payload),
                );
            }

            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: $this->extractErrorMessage($response, $payload),
                retryable: $response->serverError(),
                requestPayload: $rawRequestLog,
                responsePayload: $payload,
            );
        } catch (ConnectionException|\Throwable $e) {
            return EInvoiceProviderResult::failed(
                provider: $cfg['provider'],
                errorMessage: 'Lỗi kết nối khi kiểm tra trạng thái HĐĐT: ' . $e->getMessage(),
                retryable: true,
                requestPayload: $rawRequestLog,
                responsePayload: ['message' => $e->getMessage()],
            );
        }
    }

    /**
     * @return array{buyer_name: string, tax_code: string|null, address: string|null, email: string|null}
     */
    public function resolveBuyerMetadata(Sale $sale): array
    {
        $companyName = isset($sale->buyer_company_name) ? trim((string) $sale->buyer_company_name) : '';
        $taxCode = isset($sale->buyer_tax_code) && trim((string) $sale->buyer_tax_code) !== ''
            ? trim((string) $sale->buyer_tax_code)
            : null;
        $address = isset($sale->buyer_company_address) && trim((string) $sale->buyer_company_address) !== ''
            ? trim((string) $sale->buyer_company_address)
            : null;
        $email = isset($sale->buyer_email) && trim((string) $sale->buyer_email) !== ''
            ? trim((string) $sale->buyer_email)
            : null;

        if ($companyName !== '') {
            $buyerName = $companyName;
        } elseif ($taxCode !== null && (int) $sale->customer_id > 1 && trim((string) $sale->customer_name) !== '') {
            $buyerName = trim((string) $sale->customer_name);
        } else {
            $buyerName = EInvoice::DEFAULT_BUYER_NAME;
        }

        return [
            'buyer_name' => $buyerName,
            'tax_code' => $taxCode,
            'address' => $address,
            'email' => $email,
        ];
    }

    public function isProviderConfigured(): bool
    {
        return $this->isConfigured($this->resolveConfig());
    }

    /**
     * @return array{provider: string, base_url: string, api_key: string, secret: string, template_code: string|null, series: string|null, timeout: int}
     */
    private function resolveConfig(): array
    {
        $raw = (array) config('services.einvoice', []);

        return [
            'provider' => trim((string) ($raw['provider'] ?? 'configurable_http')) ?: 'configurable_http',
            'base_url' => trim((string) ($raw['base_url'] ?? '')),
            'api_key' => trim((string) ($raw['api_key'] ?? '')),
            'secret' => trim((string) ($raw['secret'] ?? '')),
            'template_code' => isset($raw['template_code']) && trim((string) $raw['template_code']) !== ''
                ? trim((string) $raw['template_code'])
                : null,
            'series' => isset($raw['series']) && trim((string) $raw['series']) !== ''
                ? trim((string) $raw['series'])
                : null,
            'timeout' => max(3, (int) ($raw['timeout'] ?? 15)),
        ];
    }

    /**
     * @param array<string, mixed> $cfg
     */
    private function isConfigured(array $cfg): bool
    {
        return $cfg['base_url'] !== '' && $cfg['api_key'] !== '';
    }

    /**
     * @param array<string, mixed> $cfg
     * @return array<string, string>
     */
    private function buildHeaders(array $cfg, ?string $idempotencyKey): array
    {
        $headers = [
            'Accept' => 'application/json',
        ];

        if ($cfg['api_key'] !== '') {
            $headers['Authorization'] = 'Bearer ' . $cfg['api_key'];
            $headers['X-Api-Key'] = (string) $cfg['api_key'];
        }

        if ($cfg['secret'] !== '') {
            $headers['X-Api-Secret'] = (string) $cfg['secret'];
        }

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        return $headers;
    }

    private function buildIdempotencyKey(Sale $sale): string
    {
        return 'einvoice-sale-' . $sale->id;
    }

    /**
     * @param array<string, mixed> $cfg
     * @param array<string, mixed> $rawRequestLog
     */
    private function parseIssueResponse(Response $response, array $cfg, array $rawRequestLog): EInvoiceProviderResult
    {
        $payload = $this->extractJsonOrRaw($response);

        if ($response->successful()) {
            $dataNode = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : $payload;

            $templateCode = isset($dataNode['template_code']) && trim((string) $dataNode['template_code']) !== ''
                ? trim((string) $dataNode['template_code'])
                : $cfg['template_code'];

            $series = isset($dataNode['series']) && trim((string) $dataNode['series']) !== ''
                ? trim((string) $dataNode['series'])
                : $cfg['series'];

            $number = (string) ($dataNode['number'] ?? $dataNode['invoice_number'] ?? $dataNode['invoice_no'] ?? '');
            $lookupCode = (string) ($dataNode['lookup_code'] ?? $dataNode['reservation_code'] ?? '');
            $lookupUrl = (string) ($dataNode['lookup_url'] ?? '');

            $issuedAt = !empty($dataNode['issued_at'])
                ? Carbon::parse((string) $dataNode['issued_at'])
                : now();

            return EInvoiceProviderResult::issued(
                provider: $cfg['provider'],
                templateCode: $templateCode,
                series: $series,
                number: $number !== '' ? $number : null,
                lookupCode: $lookupCode !== '' ? $lookupCode : null,
                lookupUrl: $lookupUrl !== '' ? $lookupUrl : null,
                issuedAt: $issuedAt,
                requestPayload: $rawRequestLog,
                responsePayload: $payload,
            );
        }

        $errorMessage = $this->extractErrorMessage($response, $payload);
        $isRetryable = $response->serverError() || $response->status() === 429 || $response->status() === 408;

        return EInvoiceProviderResult::failed(
            provider: $cfg['provider'],
            errorMessage: $errorMessage,
            retryable: $isRetryable,
            requestPayload: $rawRequestLog,
            responsePayload: $payload,
            templateCode: $cfg['template_code'],
            series: $cfg['series'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonOrRaw(Response $response): array
    {
        $json = $response->json();
        if (is_array($json)) {
            return $json;
        }

        return [
            'http_status' => $response->status(),
            'raw_body' => mb_substr($response->body(), 0, 2000, 'UTF-8'),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function extractErrorMessage(Response $response, array $payload): string
    {
        $remoteMsg = $payload['message']
            ?? $payload['error_message']
            ?? $payload['error']
            ?? ($payload['data']['message'] ?? null);

        if (is_string($remoteMsg) && trim($remoteMsg) !== '') {
            return sprintf('Lỗi từ nhà cung cấp HĐĐT (HTTP %d): %s', $response->status(), trim($remoteMsg));
        }

        return sprintf('Yêu cầu HĐĐT thất bại với mã trạng thái HTTP %d.', $response->status());
    }
}
