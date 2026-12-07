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

    public function parseTransaction(Request $request): IncomingBankTransaction
    {
        $payload = $request->json()->all();
        if (empty($payload)) {
            $payload = $request->all();
        }

        $dataNode = isset($payload['data']) && is_array($payload['data']) && !isset($payload['external_id'])
            ? (isset($payload['data'][0]) && is_array($payload['data'][0]) ? $payload['data'][0] : $payload['data'])
            : $payload;

        $externalId = trim((string) (
            $dataNode['external_id']
            ?? $dataNode['transaction_id']
            ?? $dataNode['referenceCode']
            ?? $dataNode['id']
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
            rawPayload: $payload,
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
