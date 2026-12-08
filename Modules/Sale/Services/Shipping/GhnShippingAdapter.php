<?php

namespace Modules\Sale\Services\Shipping;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Sale\Contracts\ShippingProvider;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\Shipment;
use Modules\Sale\Support\IncomingShipmentWebhook;
use Modules\Sale\Support\ShipmentProviderResult;
use Modules\Sale\Support\ShippingQuoteResult;
use Throwable;

class GhnShippingAdapter implements ShippingProvider
{
    public const UNCONFIGURED_MESSAGE = 'Chưa cấu hình tài khoản hãng vận chuyển';

    public function isConfigured(): bool
    {
        $cfg = (array) config('services.shipping.ghn', []);
        $baseUrl = trim((string) ($cfg['base_url'] ?? ''));
        $token = trim((string) ($cfg['token'] ?? ''));
        $shopId = trim((string) ($cfg['shop_id'] ?? ''));

        return $baseUrl !== '' && $token !== '' && $shopId !== '';
    }

    public function quote(Sale $sale, array $options = []): ShippingQuoteResult
    {
        if (!$this->isConfigured()) {
            return ShippingQuoteResult::failed(Shipment::PROVIDER_GHN, self::UNCONFIGURED_MESSAGE);
        }

        $cfg = (array) config('services.shipping.ghn', []);
        $url = $this->endpoint('/shiip/public-api/v2/shipping-order/fee');
        $headers = $this->headers();

        $weightGrams = max(1, (int) ($options['weight_grams'] ?? 500));
        $insuranceVnd = max(0, (int) round((float) ($options['insurance_value'] ?? $sale->total_amount)));

        $body = [
            'service_type_id' => (int) ($options['service_type_id'] ?? ($cfg['service_type_id'] ?? 2)),
            'from_district_id' => (int) ($options['from_district_id'] ?? ($cfg['from_district_id'] ?: 1442)),
            'from_ward_code' => (string) ($options['from_ward_code'] ?? ($cfg['from_ward_code'] ?: '20101')),
            'to_district_id' => (int) ($options['to_district_id'] ?? 1442),
            'to_ward_code' => (string) ($options['to_ward_code'] ?? $sale->shipping_ward_code ?: '20101'),
            'weight' => $weightGrams,
            'length' => max(1, (int) ($options['length_cm'] ?? 20)),
            'width' => max(1, (int) ($options['width_cm'] ?? 15)),
            'height' => max(1, (int) ($options['height_cm'] ?? 10)),
            'insurance_value' => $insuranceVnd,
            'cod_failed_amount' => 0,
            'coupon' => null,
        ];

        $requestLog = [
            'method' => 'POST',
            'endpoint' => $url,
            'headers' => $headers,
            'body' => $body,
        ];

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($headers)
                ->acceptJson()
                ->post($url, $body);

            $json = is_array($response->json()) ? $response->json() : ['raw' => $response->body()];
            $apiCode = (int) ($json['code'] ?? $response->status());

            if (!$response->successful() || $apiCode !== 200) {
                $errMsg = trim((string) ($json['message'] ?? $json['code_message_value'] ?? 'Không thể báo phí vận chuyển GHN.'));

                return ShippingQuoteResult::failed(
                    Shipment::PROVIDER_GHN,
                    $errMsg !== '' ? $errMsg : 'Không thể báo phí vận chuyển GHN.',
                    $requestLog,
                    $json
                );
            }

            $data = is_array($json['data'] ?? null) ? $json['data'] : [];
            $feeVnd = (int) round((float) ($data['total'] ?? $data['service_fee'] ?? 0));

            return ShippingQuoteResult::ok(
                provider: Shipment::PROVIDER_GHN,
                shippingFeeVnd: $feeVnd,
                serviceName: 'GHN Chuẩn',
                expectedDeliveryTime: isset($data['expected_delivery_time']) ? (string) $data['expected_delivery_time'] : null,
                requestPayload: $requestLog,
                responsePayload: $json,
            );
        } catch (Throwable $e) {
            return ShippingQuoteResult::failed(
                Shipment::PROVIDER_GHN,
                'Lỗi kết nối Giao Hàng Nhanh: ' . $e->getMessage(),
                $requestLog
            );
        }
    }

    public function createShipment(Sale $sale, array $options = []): ShipmentProviderResult
    {
        if (!$this->isConfigured()) {
            return ShipmentProviderResult::failed(Shipment::PROVIDER_GHN, self::UNCONFIGURED_MESSAGE);
        }

        $cfg = (array) config('services.shipping.ghn', []);
        $url = $this->endpoint('/shiip/public-api/v2/shipping-order/create');
        $headers = $this->headers();

        $sale->loadMissing(['saleDetails', 'shippingProvince', 'shippingWard']);

        $weightGrams = max(1, (int) ($options['weight_grams'] ?? 500));
        $feePayer = strtolower((string) ($options['fee_payer'] ?? Shipment::FEE_PAYER_SHOP));
        $paymentTypeId = $feePayer === Shipment::FEE_PAYER_BUYER ? 2 : 1;
        $codAmountVnd = max(0, (int) round((float) ($options['cod_amount'] ?? 0)));

        $lineCount = max(1, $sale->saleDetails->count());
        $perLineWeight = max(1, (int) floor($weightGrams / $lineCount));

        $items = $sale->saleDetails->map(static function ($detail) use ($perLineWeight): array {
            $qty = max(1, (int) $detail->quantity);

            return [
                'name' => (string) $detail->product_name,
                'code' => (string) ($detail->product_code ?: ('SP-' . $detail->product_id)),
                'quantity' => $qty,
                'price' => (int) round((float) $detail->unit_price),
                'weight' => max(1, (int) floor($perLineWeight / $qty)),
            ];
        })->values()->all();

        if (empty($items)) {
            $items[] = [
                'name' => 'Đơn hàng ' . $sale->reference,
                'code' => (string) $sale->reference,
                'quantity' => 1,
                'price' => (int) round((float) $sale->total_amount),
                'weight' => $weightGrams,
            ];
        }

        $body = [
            'payment_type_id' => $paymentTypeId,
            'note' => trim((string) ($options['note'] ?? $sale->note ?? '')),
            'required_note' => (string) ($options['required_note'] ?? 'KHONGCHOXEMHANG'),
            'client_order_code' => (string) $sale->reference,
            'to_name' => trim((string) ($options['receiver_name'] ?? $sale->shipping_receiver_name ?: $sale->customer_name)),
            'to_phone' => trim((string) ($options['receiver_phone'] ?? $sale->shipping_receiver_phone)),
            'to_address' => trim((string) ($options['receiver_address'] ?? $sale->formatted_shipping_address ?: $sale->shipping_address_detail)),
            'to_ward_code' => (string) ($options['to_ward_code'] ?? $sale->shipping_ward_code ?: '20101'),
            'to_district_id' => (int) ($options['to_district_id'] ?? 1442),
            'cod_amount' => $codAmountVnd,
            'content' => 'Đơn hàng ' . $sale->reference,
            'weight' => $weightGrams,
            'length' => max(1, (int) ($options['length_cm'] ?? 20)),
            'width' => max(1, (int) ($options['width_cm'] ?? 15)),
            'height' => max(1, (int) ($options['height_cm'] ?? 10)),
            'insurance_value' => max(0, (int) round((float) ($options['insurance_value'] ?? $sale->total_amount))),
            'service_type_id' => (int) ($options['service_type_id'] ?? ($cfg['service_type_id'] ?? 2)),
            'items' => $items,
        ];

        $requestLog = [
            'method' => 'POST',
            'endpoint' => $url,
            'headers' => $headers,
            'body' => $body,
        ];

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($headers)
                ->acceptJson()
                ->post($url, $body);

            $json = is_array($response->json()) ? $response->json() : ['raw' => $response->body()];
            $apiCode = (int) ($json['code'] ?? $response->status());

            if (!$response->successful() || $apiCode !== 200) {
                $errMsg = trim((string) ($json['message'] ?? $json['code_message_value'] ?? 'Không thể tạo vận đơn GHN.'));

                return ShipmentProviderResult::failed(
                    Shipment::PROVIDER_GHN,
                    $errMsg !== '' ? $errMsg : 'Không thể tạo vận đơn GHN.',
                    Shipment::STATUS_PENDING,
                    $requestLog,
                    $json
                );
            }

            $data = is_array($json['data'] ?? null) ? $json['data'] : [];
            $trackingCode = trim((string) ($data['order_code'] ?? ''));
            if ($trackingCode === '') {
                return ShipmentProviderResult::failed(
                    Shipment::PROVIDER_GHN,
                    'Phản hồi từ GHN thiếu mã vận đơn (order_code).',
                    Shipment::STATUS_PENDING,
                    $requestLog,
                    $json
                );
            }

            $feeVnd = isset($data['total_fee']) ? (int) round((float) $data['total_fee']) : null;
            $status = isset($data['status'])
                ? self::mapStatus((string) $data['status'])
                : Shipment::STATUS_READY_TO_PICK;

            return ShipmentProviderResult::ok(
                provider: Shipment::PROVIDER_GHN,
                status: $status,
                trackingCode: $trackingCode,
                shippingFeeVnd: $feeVnd,
                expectedDeliveryTime: isset($data['expected_delivery_time']) ? (string) $data['expected_delivery_time'] : null,
                requestPayload: $requestLog,
                responsePayload: $json,
            );
        } catch (Throwable $e) {
            return ShipmentProviderResult::failed(
                Shipment::PROVIDER_GHN,
                'Lỗi kết nối Giao Hàng Nhanh: ' . $e->getMessage(),
                Shipment::STATUS_PENDING,
                $requestLog
            );
        }
    }

    public function cancel(Shipment $shipment, string $reason = ''): ShipmentProviderResult
    {
        if (!$this->isConfigured()) {
            return ShipmentProviderResult::failed(Shipment::PROVIDER_GHN, self::UNCONFIGURED_MESSAGE);
        }

        $url = $this->endpoint('/shiip/public-api/v2/switch-status/cancel');
        $headers = $this->headers();
        $body = [
            'order_codes' => [(string) $shipment->tracking_code],
        ];

        $requestLog = [
            'method' => 'POST',
            'endpoint' => $url,
            'headers' => $headers,
            'body' => $body,
        ];

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($headers)
                ->acceptJson()
                ->post($url, $body);

            $json = is_array($response->json()) ? $response->json() : ['raw' => $response->body()];
            $apiCode = (int) ($json['code'] ?? $response->status());

            $firstResult = isset($json['data'][0]) && is_array($json['data'][0]) ? $json['data'][0] : null;
            $explicitlyRejected = $firstResult !== null
                && array_key_exists('result', $firstResult)
                && $firstResult['result'] === false;

            if (!$response->successful() || $apiCode !== 200 || $explicitlyRejected) {
                $errMsg = trim((string) (
                    $firstResult['message']
                    ?? $json['message']
                    ?? 'Không thể hủy vận đơn GHN.'
                ));

                return ShipmentProviderResult::failed(
                    Shipment::PROVIDER_GHN,
                    $errMsg !== '' ? $errMsg : 'Không thể hủy vận đơn GHN.',
                    (string) $shipment->status,
                    $requestLog,
                    $json
                );
            }

            return ShipmentProviderResult::ok(
                provider: Shipment::PROVIDER_GHN,
                status: Shipment::STATUS_CANCELLED,
                trackingCode: $shipment->tracking_code,
                shippingFeeVnd: (int) round((float) $shipment->shipping_fee),
                expectedDeliveryTime: null,
                requestPayload: $requestLog,
                responsePayload: $json,
            );
        } catch (Throwable $e) {
            return ShipmentProviderResult::failed(
                Shipment::PROVIDER_GHN,
                'Lỗi kết nối Giao Hàng Nhanh: ' . $e->getMessage(),
                (string) $shipment->status,
                $requestLog
            );
        }
    }

    public function track(Shipment $shipment): ShipmentProviderResult
    {
        if (!$this->isConfigured()) {
            return ShipmentProviderResult::failed(Shipment::PROVIDER_GHN, self::UNCONFIGURED_MESSAGE);
        }

        $url = $this->endpoint('/shiip/public-api/v2/shipping-order/detail');
        $headers = $this->headers();
        $body = [
            'order_code' => (string) $shipment->tracking_code,
        ];

        $requestLog = [
            'method' => 'POST',
            'endpoint' => $url,
            'headers' => $headers,
            'body' => $body,
        ];

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($headers)
                ->acceptJson()
                ->post($url, $body);

            $json = is_array($response->json()) ? $response->json() : ['raw' => $response->body()];
            $apiCode = (int) ($json['code'] ?? $response->status());

            if (!$response->successful() || $apiCode !== 200) {
                $errMsg = trim((string) ($json['message'] ?? 'Không thể tra cứu trạng thái vận đơn GHN.'));

                return ShipmentProviderResult::failed(
                    Shipment::PROVIDER_GHN,
                    $errMsg !== '' ? $errMsg : 'Không thể tra cứu trạng thái vận đơn GHN.',
                    (string) $shipment->status,
                    $requestLog,
                    $json
                );
            }

            $data = is_array($json['data'] ?? null) ? $json['data'] : [];
            $rawStatus = (string) ($data['status'] ?? $shipment->status);
            $mappedStatus = self::mapStatusOrNull($rawStatus) ?? (string) $shipment->status;
            $feeVnd = isset($data['total_fee']) ? (int) round((float) $data['total_fee']) : null;

            return ShipmentProviderResult::ok(
                provider: Shipment::PROVIDER_GHN,
                status: $mappedStatus,
                trackingCode: trim((string) ($data['order_code'] ?? $shipment->tracking_code)),
                shippingFeeVnd: $feeVnd,
                expectedDeliveryTime: isset($data['leadtime']) ? (string) $data['leadtime'] : null,
                requestPayload: $requestLog,
                responsePayload: $json,
            );
        } catch (Throwable $e) {
            return ShipmentProviderResult::failed(
                Shipment::PROVIDER_GHN,
                'Lỗi kết nối Giao Hàng Nhanh: ' . $e->getMessage(),
                (string) $shipment->status,
                $requestLog
            );
        }
    }

    public function parseWebhook(Request $request): IncomingShipmentWebhook
    {
        $payload = $request->json()->all();
        if (empty($payload)) {
            $payload = $request->all();
        }

        $trackingCode = trim((string) (
            $payload['OrderCode']
            ?? $payload['order_code']
            ?? $payload['tracking_code']
            ?? ''
        ));

        if ($trackingCode === '') {
            throw ValidationException::withMessages([
                'OrderCode' => ['Thiếu mã vận đơn GHN (OrderCode).'],
            ]);
        }

        $rawStatus = trim((string) (
            $payload['Status']
            ?? $payload['status']
            ?? ''
        ));

        if ($rawStatus === '') {
            throw ValidationException::withMessages([
                'Status' => ['Thiếu trạng thái vận đơn GHN (Status).'],
            ]);
        }

        $feeVnd = isset($payload['TotalFee']) || isset($payload['total_fee'])
            ? (int) round((float) ($payload['TotalFee'] ?? $payload['total_fee']))
            : null;

        $codVnd = isset($payload['CODAmount']) || isset($payload['cod_amount'])
            ? (int) round((float) ($payload['CODAmount'] ?? $payload['cod_amount']))
            : null;

        $reason = trim((string) ($payload['Reason'] ?? $payload['Description'] ?? $payload['reason'] ?? ''));

        $occurredAt = null;
        $rawTime = $payload['Time'] ?? $payload['time'] ?? null;
        if (!empty($rawTime)) {
            try {
                $occurredAt = Carbon::parse((string) $rawTime);
            } catch (Throwable) {
                $occurredAt = null;
            }
        }

        return new IncomingShipmentWebhook(
            provider: Shipment::PROVIDER_GHN,
            trackingCode: $trackingCode,
            status: self::mapStatusOrNull($rawStatus) ?? '',
            providerStatus: $rawStatus,
            shippingFeeVnd: $feeVnd,
            codAmountVnd: $codVnd,
            reason: $reason !== '' ? $reason : null,
            occurredAt: $occurredAt,
            rawPayload: $payload,
        );
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $secret = trim((string) config('services.shipping.ghn.webhook_secret', ''));

        return self::verifyHmacOrSecretHeader($request, $secret, [
            'X-Ghn-Signature',
            'X-Shipping-Signature',
            'X-Webhook-Signature',
            'X-Hub-Signature-256',
        ]);
    }

    /**
     * @param array<int, string> $hmacHeaders
     */
    public static function verifyHmacOrSecretHeader(Request $request, string $secret, array $hmacHeaders): bool
    {
        if ($secret === '') {
            return false;
        }

        foreach ($hmacHeaders as $headerName) {
            $provided = trim((string) $request->header($headerName, ''));
            if ($provided !== '') {
                $normalized = preg_replace('/^sha256=/i', '', $provided) ?? '';
                $computed = hash_hmac('sha256', (string) $request->getContent(), $secret);
                if ($normalized !== '' && hash_equals($computed, strtolower($normalized))) {
                    return true;
                }
            }
        }

        $directSecret = trim((string) (
            $request->header('X-Webhook-Secret')
            ?? $request->header('Token')
            ?? ''
        ));

        if ($directSecret === '') {
            $authHeader = trim((string) $request->header('Authorization', ''));
            if ($authHeader !== '') {
                $directSecret = trim((string) preg_replace('/^(Bearer|Apikey|Token)\s+/i', '', $authHeader));
            }
        }

        if ($directSecret !== '' && hash_equals($secret, $directSecret)) {
            return true;
        }

        return false;
    }

    public static function mapStatus(string $rawStatus): string
    {
        return self::mapStatusOrNull($rawStatus) ?? Shipment::STATUS_READY_TO_PICK;
    }

    /**
     * Strict mapping: returns null for a status this integration does not know, so callers can ignore it
     * instead of silently moving the shipment back to "ready_to_pick".
     */
    public static function mapStatusOrNull(string $rawStatus): ?string
    {
        $normalized = strtolower(trim($rawStatus));

        return match ($normalized) {
            'pending' => Shipment::STATUS_PENDING,
            'ready_to_pick', 'picking_delay' => Shipment::STATUS_READY_TO_PICK,
            'picking', 'money_collect_picking' => Shipment::STATUS_PICKING,
            'picked', 'storing', 'transporting', 'sorting', 'delivering', 'money_collect_delivering', 'delivery_fail' => Shipment::STATUS_DELIVERING,
            'delivered' => Shipment::STATUS_DELIVERED,
            'waiting_to_return', 'return', 'return_transporting', 'return_sorting', 'returning', 'return_fail' => Shipment::STATUS_RETURN,
            'returned' => Shipment::STATUS_RETURNED,
            'cancel', 'cancelled' => Shipment::STATUS_CANCELLED,
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        $cfg = (array) config('services.shipping.ghn', []);

        return [
            'Token' => trim((string) ($cfg['token'] ?? '')),
            'ShopId' => trim((string) ($cfg['shop_id'] ?? '')),
            'Accept' => 'application/json',
        ];
    }

    private function endpoint(string $path): string
    {
        $baseUrl = rtrim(trim((string) config('services.shipping.ghn.base_url', 'https://dev-online-gateway.ghn.vn')), '/');

        return $baseUrl . '/' . ltrim($path, '/');
    }

    private function timeout(): int
    {
        return max(3, (int) config('services.shipping.ghn.timeout', 15));
    }
}
