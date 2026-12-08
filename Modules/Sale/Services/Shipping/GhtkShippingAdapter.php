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

class GhtkShippingAdapter implements ShippingProvider
{
    public const UNCONFIGURED_MESSAGE = 'Chưa cấu hình tài khoản hãng vận chuyển';

    public function isConfigured(): bool
    {
        $cfg = (array) config('services.shipping.ghtk', []);
        $baseUrl = trim((string) ($cfg['base_url'] ?? ''));
        $token = trim((string) ($cfg['token'] ?? ''));

        return $baseUrl !== '' && $token !== '';
    }

    public function quote(Sale $sale, array $options = []): ShippingQuoteResult
    {
        if (!$this->isConfigured()) {
            return ShippingQuoteResult::failed(Shipment::PROVIDER_GHTK, self::UNCONFIGURED_MESSAGE);
        }

        $cfg = (array) config('services.shipping.ghtk', []);
        $url = $this->endpoint('/services/shipment/fee');
        $headers = $this->headers();

        $sale->loadMissing(['shippingProvince', 'shippingWard']);

        $weightGrams = max(1, (int) ($options['weight_grams'] ?? 500));
        $insuranceVnd = max(0, (int) round((float) ($options['insurance_value'] ?? $sale->total_amount)));

        $query = [
            'pick_province' => (string) ($options['pick_province'] ?? ($cfg['pick_province'] ?: 'TP. Hồ Chí Minh')),
            'pick_district' => (string) ($options['pick_district'] ?? ($cfg['pick_district'] ?: 'Quận 1')),
            'pick_ward' => (string) ($options['pick_ward'] ?? ($cfg['pick_ward'] ?: 'Phường Bến Nghé')),
            'address' => trim((string) ($options['receiver_address'] ?? $sale->shipping_address_detail ?: $sale->formatted_shipping_address)),
            'province' => trim((string) ($options['province_name'] ?? $sale->shippingProvince?->name ?: 'TP. Hồ Chí Minh')),
            'district' => trim((string) ($options['district_name'] ?? $sale->shippingWard?->name ?: 'Quận 1')),
            'ward' => trim((string) ($options['ward_name'] ?? $sale->shippingWard?->name ?: '')),
            'weight' => $weightGrams,
            'value' => $insuranceVnd,
            'deliver_option' => (string) ($options['deliver_option'] ?? 'none'),
        ];

        $requestLog = [
            'method' => 'GET',
            'endpoint' => $url,
            'headers' => $headers,
            'query' => $query,
        ];

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($headers)
                ->acceptJson()
                ->get($url, $query);

            $json = is_array($response->json()) ? $response->json() : ['raw' => $response->body()];
            $ok = $response->successful() && (bool) ($json['success'] ?? false) === true;

            $feeNode = is_array($json['fee'] ?? null) ? $json['fee'] : [];
            if (!$ok || (array_key_exists('delivery', $feeNode) && $feeNode['delivery'] === false)) {
                $errMsg = trim((string) ($json['message'] ?? 'Khu vực này hiện chưa hỗ trợ giao hàng GHTK.'));

                return ShippingQuoteResult::failed(
                    Shipment::PROVIDER_GHTK,
                    $errMsg !== '' ? $errMsg : 'Không thể báo phí vận chuyển GHTK.',
                    $requestLog,
                    $json
                );
            }

            $baseFee = (int) round((float) ($feeNode['fee'] ?? $feeNode['options']['shipMoney'] ?? 0));
            $insFee = (int) round((float) ($feeNode['insurance_fee'] ?? 0));

            return ShippingQuoteResult::ok(
                provider: Shipment::PROVIDER_GHTK,
                shippingFeeVnd: $baseFee + $insFee,
                serviceName: 'GHTK Tiêu chuẩn',
                expectedDeliveryTime: null,
                requestPayload: $requestLog,
                responsePayload: $json,
            );
        } catch (Throwable $e) {
            return ShippingQuoteResult::failed(
                Shipment::PROVIDER_GHTK,
                'Lỗi kết nối Giao Hàng Tiết Kiệm: ' . $e->getMessage(),
                $requestLog
            );
        }
    }

    public function createShipment(Sale $sale, array $options = []): ShipmentProviderResult
    {
        if (!$this->isConfigured()) {
            return ShipmentProviderResult::failed(Shipment::PROVIDER_GHTK, self::UNCONFIGURED_MESSAGE);
        }

        $cfg = (array) config('services.shipping.ghtk', []);
        $url = $this->endpoint('/services/shipment/order');
        $headers = $this->headers();

        $sale->loadMissing(['saleDetails', 'shippingProvince', 'shippingWard']);

        $weightGrams = max(1, (int) ($options['weight_grams'] ?? 500));
        $feePayer = strtolower((string) ($options['fee_payer'] ?? Shipment::FEE_PAYER_SHOP));
        $isFreeship = $feePayer === Shipment::FEE_PAYER_BUYER ? '0' : '1';
        $codAmountVnd = max(0, (int) round((float) ($options['cod_amount'] ?? 0)));

        $totalQty = max(1, (int) $sale->saleDetails->sum('quantity'));
        $perUnitWeightKg = round(max(0.01, ($weightGrams / 1000) / $totalQty), 3);

        $products = $sale->saleDetails->map(static function ($detail) use ($perUnitWeightKg): array {
            return [
                'name' => (string) $detail->product_name,
                'weight' => $perUnitWeightKg,
                'quantity' => max(1, (int) $detail->quantity),
                'product_code' => (string) ($detail->product_code ?: ('SP-' . $detail->product_id)),
            ];
        })->values()->all();

        if (empty($products)) {
            $products[] = [
                'name' => 'Đơn hàng ' . $sale->reference,
                'weight' => round($weightGrams / 1000, 3),
                'quantity' => 1,
                'product_code' => (string) $sale->reference,
            ];
        }

        $store = function_exists('settings') ? settings() : null;

        $body = [
            'products' => $products,
            'order' => [
                'id' => (string) $sale->reference,
                'pick_name' => (string) ($cfg['pick_name'] ?: ($store?->company_name ?: 'Nhà Đòm POS')),
                'pick_address' => (string) ($cfg['pick_address'] ?: ($store?->company_address ?: '123 Lê Lợi')),
                'pick_province' => (string) ($cfg['pick_province'] ?: 'TP. Hồ Chí Minh'),
                'pick_district' => (string) ($cfg['pick_district'] ?: 'Quận 1'),
                'pick_ward' => (string) ($cfg['pick_ward'] ?: 'Phường Bến Nghé'),
                'pick_tel' => (string) ($cfg['pick_tel'] ?: ($store?->company_phone ?: '0909000000')),
                'tel' => trim((string) ($options['receiver_phone'] ?? $sale->shipping_receiver_phone)),
                'name' => trim((string) ($options['receiver_name'] ?? $sale->shipping_receiver_name ?: $sale->customer_name)),
                'address' => trim((string) ($options['receiver_address'] ?? $sale->shipping_address_detail ?: $sale->formatted_shipping_address)),
                'province' => trim((string) ($options['province_name'] ?? $sale->shippingProvince?->name ?: 'TP. Hồ Chí Minh')),
                'district' => trim((string) ($options['district_name'] ?? $sale->shippingWard?->name ?: 'Quận 1')),
                'ward' => trim((string) ($options['ward_name'] ?? $sale->shippingWard?->name ?: '')),
                'hamlet' => 'Khác',
                'is_freeship' => $isFreeship,
                'pick_money' => $codAmountVnd,
                'note' => trim((string) ($options['note'] ?? $sale->note ?? '')),
                'value' => max(0, (int) round((float) ($options['insurance_value'] ?? $sale->total_amount))),
                'total_weight' => round($weightGrams / 1000, 3),
            ],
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
            $ok = $response->successful() && (bool) ($json['success'] ?? false) === true;

            if (!$ok) {
                $errMsg = trim((string) ($json['message'] ?? 'Không thể tạo vận đơn GHTK.'));

                return ShipmentProviderResult::failed(
                    Shipment::PROVIDER_GHTK,
                    $errMsg !== '' ? $errMsg : 'Không thể tạo vận đơn GHTK.',
                    Shipment::STATUS_PENDING,
                    $requestLog,
                    $json
                );
            }

            $orderNode = is_array($json['order'] ?? null) ? $json['order'] : [];
            $trackingCode = trim((string) ($orderNode['label'] ?? $orderNode['tracking_id'] ?? ''));

            if ($trackingCode === '') {
                return ShipmentProviderResult::failed(
                    Shipment::PROVIDER_GHTK,
                    'Phản hồi từ GHTK thiếu mã vận đơn (label).',
                    Shipment::STATUS_PENDING,
                    $requestLog,
                    $json
                );
            }

            $feeVnd = isset($orderNode['fee']) ? (int) round((float) $orderNode['fee']) : null;
            $status = isset($orderNode['status_id'])
                ? self::mapStatus($orderNode['status_id'])
                : Shipment::STATUS_READY_TO_PICK;

            return ShipmentProviderResult::ok(
                provider: Shipment::PROVIDER_GHTK,
                status: $status,
                trackingCode: $trackingCode,
                shippingFeeVnd: $feeVnd,
                expectedDeliveryTime: isset($orderNode['estimated_deliver_time']) ? (string) $orderNode['estimated_deliver_time'] : null,
                requestPayload: $requestLog,
                responsePayload: $json,
            );
        } catch (Throwable $e) {
            return ShipmentProviderResult::failed(
                Shipment::PROVIDER_GHTK,
                'Lỗi kết nối Giao Hàng Tiết Kiệm: ' . $e->getMessage(),
                Shipment::STATUS_PENDING,
                $requestLog
            );
        }
    }

    public function cancel(Shipment $shipment, string $reason = ''): ShipmentProviderResult
    {
        if (!$this->isConfigured()) {
            return ShipmentProviderResult::failed(Shipment::PROVIDER_GHTK, self::UNCONFIGURED_MESSAGE);
        }

        $tracking = rawurlencode(trim((string) $shipment->tracking_code));
        $url = $this->endpoint('/services/shipment/cancel/' . $tracking);
        $headers = $this->headers();

        $requestLog = [
            'method' => 'POST',
            'endpoint' => $url,
            'headers' => $headers,
            'body' => $reason !== '' ? ['reason' => $reason] : [],
        ];

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($headers)
                ->acceptJson()
                ->post($url, $reason !== '' ? ['reason' => $reason] : []);

            $json = is_array($response->json()) ? $response->json() : ['raw' => $response->body()];
            $ok = $response->successful() && (bool) ($json['success'] ?? false) === true;

            if (!$ok) {
                $errMsg = trim((string) ($json['message'] ?? 'Không thể hủy vận đơn GHTK.'));

                return ShipmentProviderResult::failed(
                    Shipment::PROVIDER_GHTK,
                    $errMsg !== '' ? $errMsg : 'Không thể hủy vận đơn GHTK.',
                    (string) $shipment->status,
                    $requestLog,
                    $json
                );
            }

            return ShipmentProviderResult::ok(
                provider: Shipment::PROVIDER_GHTK,
                status: Shipment::STATUS_CANCELLED,
                trackingCode: $shipment->tracking_code,
                shippingFeeVnd: (int) round((float) $shipment->shipping_fee),
                expectedDeliveryTime: null,
                requestPayload: $requestLog,
                responsePayload: $json,
            );
        } catch (Throwable $e) {
            return ShipmentProviderResult::failed(
                Shipment::PROVIDER_GHTK,
                'Lỗi kết nối Giao Hàng Tiết Kiệm: ' . $e->getMessage(),
                (string) $shipment->status,
                $requestLog
            );
        }
    }

    public function track(Shipment $shipment): ShipmentProviderResult
    {
        if (!$this->isConfigured()) {
            return ShipmentProviderResult::failed(Shipment::PROVIDER_GHTK, self::UNCONFIGURED_MESSAGE);
        }

        $tracking = rawurlencode(trim((string) $shipment->tracking_code));
        $url = $this->endpoint('/services/shipment/v2/' . $tracking);
        $headers = $this->headers();

        $requestLog = [
            'method' => 'GET',
            'endpoint' => $url,
            'headers' => $headers,
        ];

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($headers)
                ->acceptJson()
                ->get($url);

            $json = is_array($response->json()) ? $response->json() : ['raw' => $response->body()];
            $ok = $response->successful() && (bool) ($json['success'] ?? false) === true;

            if (!$ok) {
                $errMsg = trim((string) ($json['message'] ?? 'Không thể tra cứu vận đơn GHTK.'));

                return ShipmentProviderResult::failed(
                    Shipment::PROVIDER_GHTK,
                    $errMsg !== '' ? $errMsg : 'Không thể tra cứu vận đơn GHTK.',
                    (string) $shipment->status,
                    $requestLog,
                    $json
                );
            }

            $orderNode = is_array($json['order'] ?? null) ? $json['order'] : [];
            $rawStatus = $orderNode['status'] ?? $orderNode['status_id'] ?? $shipment->status;
            $mappedStatus = self::mapStatusOrNull($rawStatus) ?? (string) $shipment->status;
            $feeVnd = isset($orderNode['ship_money'])
                ? (int) round((float) $orderNode['ship_money'])
                : null;

            return ShipmentProviderResult::ok(
                provider: Shipment::PROVIDER_GHTK,
                status: $mappedStatus,
                trackingCode: trim((string) ($orderNode['label_id'] ?? $shipment->tracking_code)),
                shippingFeeVnd: $feeVnd,
                expectedDeliveryTime: isset($orderNode['deliver_date']) ? (string) $orderNode['deliver_date'] : null,
                requestPayload: $requestLog,
                responsePayload: $json,
            );
        } catch (Throwable $e) {
            return ShipmentProviderResult::failed(
                Shipment::PROVIDER_GHTK,
                'Lỗi kết nối Giao Hàng Tiết Kiệm: ' . $e->getMessage(),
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
            $payload['label_id']
            ?? $payload['label']
            ?? $payload['tracking_code']
            ?? $payload['order_code']
            ?? ''
        ));

        if ($trackingCode === '') {
            throw ValidationException::withMessages([
                'label_id' => ['Thiếu mã vận đơn GHTK (label_id).'],
            ]);
        }

        if (!array_key_exists('status_id', $payload) && !array_key_exists('status', $payload)) {
            throw ValidationException::withMessages([
                'status_id' => ['Thiếu mã trạng thái vận đơn GHTK (status_id).'],
            ]);
        }

        $rawStatus = $payload['status_id'] ?? $payload['status'];

        $feeVnd = isset($payload['fee']) || isset($payload['ship_money'])
            ? (int) round((float) ($payload['fee'] ?? $payload['ship_money']))
            : null;

        $codVnd = isset($payload['pick_money']) || isset($payload['cod_amount'])
            ? (int) round((float) ($payload['pick_money'] ?? $payload['cod_amount']))
            : null;

        $reason = trim((string) ($payload['reason'] ?? $payload['reason_code'] ?? ''));

        $occurredAt = null;
        $rawTime = $payload['action_time'] ?? $payload['time'] ?? null;
        if (!empty($rawTime)) {
            try {
                $occurredAt = Carbon::parse((string) $rawTime);
            } catch (Throwable) {
                $occurredAt = null;
            }
        }

        return new IncomingShipmentWebhook(
            provider: Shipment::PROVIDER_GHTK,
            trackingCode: $trackingCode,
            status: self::mapStatusOrNull($rawStatus) ?? '',
            providerStatus: (string) $rawStatus,
            shippingFeeVnd: $feeVnd,
            codAmountVnd: $codVnd,
            reason: $reason !== '' ? $reason : null,
            occurredAt: $occurredAt,
            rawPayload: $payload,
        );
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $secret = trim((string) config('services.shipping.ghtk.webhook_secret', ''));

        return GhnShippingAdapter::verifyHmacOrSecretHeader($request, $secret, [
            'X-Ghtk-Signature',
            'X-Shipping-Signature',
            'X-Webhook-Signature',
            'X-Hub-Signature-256',
        ]);
    }

    public static function mapStatus(int|string $rawStatus): string
    {
        return self::mapStatusOrNull($rawStatus) ?? Shipment::STATUS_READY_TO_PICK;
    }

    /**
     * Strict mapping: null for an unknown GHTK status (callers ignore it instead of regressing the shipment).
     */
    public static function mapStatusOrNull(int|string $rawStatus): ?string
    {
        if (is_numeric($rawStatus)) {
            return match ((int) $rawStatus) {
                -1 => Shipment::STATUS_CANCELLED,
                1 => Shipment::STATUS_PENDING,
                2, 7, 8 => Shipment::STATUS_READY_TO_PICK,
                3, 12, 123, 127, 128 => Shipment::STATUS_PICKING,
                4, 10 => Shipment::STATUS_DELIVERING,
                5, 6, 45 => Shipment::STATUS_DELIVERED,
                9, 13, 20, 49 => Shipment::STATUS_RETURN,
                11, 21 => Shipment::STATUS_RETURNED,
                default => null,
            };
        }

        return GhnShippingAdapter::mapStatusOrNull((string) $rawStatus);
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        $cfg = (array) config('services.shipping.ghtk', []);

        return [
            'Token' => trim((string) ($cfg['token'] ?? '')),
            'Accept' => 'application/json',
        ];
    }

    private function endpoint(string $path): string
    {
        $baseUrl = rtrim(trim((string) config('services.shipping.ghtk.base_url', 'https://services.giaohangtietkiem.vn')), '/');

        return $baseUrl . '/' . ltrim($path, '/');
    }

    private function timeout(): int
    {
        return max(3, (int) config('services.shipping.ghtk.timeout', 15));
    }
}
