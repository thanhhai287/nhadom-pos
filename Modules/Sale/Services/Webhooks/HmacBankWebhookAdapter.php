<?php

namespace Modules\Sale\Services\Webhooks;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Sale\Contracts\BankWebhookProvider;
use Modules\Sale\Support\IncomingBankTransaction;

class HmacBankWebhookAdapter implements BankWebhookProvider
{
    public function __construct(
        private readonly string $providerName,
        private readonly ?string $hmacSecret = null,
        private readonly ?string $apiKey = null,
    ) {
    }

    public function name(): string
    {
        return $this->providerName;
    }

    public function verifySignature(Request $request): bool
    {
        $hasHmacSecret = $this->hmacSecret !== null && trim($this->hmacSecret) !== '';
        $hasApiKey = $this->apiKey !== null && trim($this->apiKey) !== '';

        if (!$hasHmacSecret && !$hasApiKey) {
            return false;
        }

        if ($hasHmacSecret && $this->providerName === 'payos') {
            return $this->verifyPayOsSignature($request, trim($this->hmacSecret));
        }

        if ($hasHmacSecret) {
            $providedSignature = (string) (
                $request->header('X-Bank-Signature')
                ?? $request->header('X-Webhook-Signature')
                ?? $request->input('signature', '')
            );

            if ($providedSignature !== '') {
                $normalizedSig = preg_replace('/^sha256=/i', '', trim($providedSignature)) ?? '';
                $computed = hash_hmac('sha256', (string) $request->getContent(), trim($this->hmacSecret));
                if (hash_equals($computed, strtolower($normalizedSig))) {
                    return true;
                }
            }
        }

        if ($hasApiKey) {
            $authHeader = trim((string) $request->header('Authorization', ''));
            $secureToken = trim((string) $request->header('Secure-Token', $request->header('X-Api-Key', '')));

            $extractedKey = '';
            if ($authHeader !== '') {
                $extractedKey = preg_replace('/^(Apikey|Bearer)\s+/i', '', $authHeader) ?? '';
            } elseif ($secureToken !== '') {
                $extractedKey = $secureToken;
            }

            if ($extractedKey !== '' && hash_equals(trim($this->apiKey), trim($extractedKey))) {
                return true;
            }
        }

        return false;
    }

    /**
     * PayOS webhook signature (per the official payOS SDKs): the `signature` field in the JSON body is
     * HMAC-SHA256 (hex, checksum key) of the `data` object serialized as `key=value` pairs sorted by key and
     * joined with `&` (null -> empty string, arrays -> JSON of key-sorted objects).
     * NOTE: implemented from the SDK algorithm; verify against a real payOS test webhook before going live.
     */
    private function verifyPayOsSignature(Request $request, string $checksumKey): bool
    {
        $payload = $request->json()->all();
        $provided = strtolower(trim((string) ($payload['signature'] ?? '')));
        $data = $payload['data'] ?? null;

        if ($provided === '' || !is_array($data)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', self::payOsQueryString($data), $checksumKey), $provided);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function payOsQueryString(array $data): string
    {
        ksort($data);
        $pairs = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = json_encode(array_map(static function ($item) {
                    if (is_array($item)) {
                        ksort($item);
                    }

                    return $item;
                }, $value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif ($value === null || $value === 'null' || $value === 'undefined') {
                $value = '';
            }
            $pairs[] = $key . '=' . $value;
        }

        return implode('&', $pairs);
    }

    public function parseTransaction(Request $request): IncomingBankTransaction
    {
        $transactions = $this->parseTransactions($request);
        if (empty($transactions)) {
            throw ValidationException::withMessages([
                'amount' => ['Webhook không chứa giao dịch tiền vào hợp lệ.'],
            ]);
        }

        return $transactions[0];
    }

    /**
     * Parse every transaction contained in the webhook (Casso/SePay may batch several items in `data`).
     * Outgoing (debit) transactions are skipped: only money received can settle a sale.
     *
     * @return array<int, IncomingBankTransaction>
     */
    public function parseTransactions(Request $request): array
    {
        $payload = $request->json()->all();
        if (empty($payload)) {
            $payload = $request->all();
        }

        if ($this->providerName === 'payos' && array_key_exists('success', $payload) && $payload['success'] === false) {
            return [];
        }

        if (isset($payload['data']) && is_array($payload['data']) && !isset($payload['external_id'])) {
            $nodes = array_is_list($payload['data']) ? $payload['data'] : [$payload['data']];
        } else {
            $nodes = [$payload];
        }

        $nodes = array_values(array_filter($nodes, static fn ($node): bool => is_array($node)));
        $isBatch = count($nodes) > 1;

        $transactions = [];
        $firstError = null;
        foreach ($nodes as $node) {
            if (self::isOutgoingTransaction($node)) {
                continue;
            }

            try {
                $transactions[] = $this->buildIncoming($node, $isBatch ? $node : $payload);
            } catch (ValidationException $e) {
                $firstError ??= $e;
            }
        }

        if (empty($transactions) && $firstError !== null) {
            throw $firstError;
        }

        return $transactions;
    }

    /**
     * @param array<string, mixed> $node
     */
    public static function isOutgoingTransaction(array $node): bool
    {
        foreach (['transferType', 'transfer_type', 'direction', 'type'] as $key) {
            if (isset($node[$key]) && is_string($node[$key])) {
                $value = strtolower(trim($node[$key]));
                if (in_array($value, ['out', 'debit', 'outgoing', 'dr', 'withdrawal'], true)) {
                    return true;
                }
            }
        }

        $rawAmount = $node['amount'] ?? $node['transferAmount'] ?? null;

        return is_numeric($rawAmount) && (float) $rawAmount < 0;
    }

    /**
     * @param array<string, mixed> $dataNode
     * @param array<string, mixed> $rawPayload
     */
    private function buildIncoming(array $dataNode, array $rawPayload): IncomingBankTransaction
    {
        $externalId = trim((string) (
            $dataNode['external_id']
            ?? $dataNode['transaction_id']
            ?? $dataNode['referenceCode']
            ?? $dataNode['id']
            ?? $dataNode['reference']
            ?? ''
        ));

        if ($externalId === '') {
            throw ValidationException::withMessages([
                'external_id' => ['Thiếu mã giao dịch ngân hàng (external_id).'],
            ]);
        }

        $rawAmount = $dataNode['amount'] ?? $dataNode['transferAmount'] ?? 0;
        $amountVnd = (int) round((float) $rawAmount);
        if ($amountVnd <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Số tiền giao dịch phải lớn hơn 0.'],
            ]);
        }

        $accountNo = isset($dataNode['account_no']) || isset($dataNode['accountNumber'])
            ? trim((string) ($dataNode['account_no'] ?? $dataNode['accountNumber']))
            : null;

        $content = isset($dataNode['content']) || isset($dataNode['description'])
            ? trim((string) ($dataNode['content'] ?? $dataNode['description']))
            : null;

        $paymentRef = isset($dataNode['payment_ref']) && trim((string) $dataNode['payment_ref']) !== ''
            ? strtoupper(trim((string) $dataNode['payment_ref']))
            : self::extractPaymentRefFromContent($content);

        return new IncomingBankTransaction(
            provider: $this->providerName,
            externalId: $externalId,
            paymentRef: $paymentRef,
            amountVnd: $amountVnd,
            accountNo: $accountNo !== '' ? $accountNo : null,
            content: $content !== '' ? $content : null,
            rawPayload: $rawPayload,
        );
    }

    public static function extractPaymentRefFromContent(?string $content): ?string
    {
        if ($content === null || trim($content) === '') {
            return null;
        }

        if (preg_match('/\b(ND[A-Z0-9]{8})\b/i', $content, $matches)) {
            return strtoupper($matches[1]);
        }

        return null;
    }
}
