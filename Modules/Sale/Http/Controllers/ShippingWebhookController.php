<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Sale\Services\ShippingService;

class ShippingWebhookController extends Controller
{
    public function __construct(
        private readonly ShippingService $shippingService
    ) {
    }

    public function handle(Request $request, string $provider): JsonResponse
    {
        $adapter = $this->shippingService->resolveProvider($provider);
        if ($adapter === null) {
            return response()->json([
                'message' => 'Hãng vận chuyển webhook không được hỗ trợ.',
            ], 404);
        }

        if (!$this->shippingService->verifyWebhookSignature($provider, $request)) {
            return response()->json([
                'message' => 'Chữ ký xác thực webhook vận chuyển không hợp lệ.',
            ], 401);
        }

        $outcome = $this->shippingService->processWebhook($provider, $request);

        return response()->json([
            'status' => (!$outcome['matched'] || ($outcome['ignored'] ?? false))
                ? 'ignored'
                : ($outcome['duplicate'] ? 'duplicate' : 'processed'),
            'matched' => $outcome['matched'],
            'duplicate' => $outcome['duplicate'],
            'shipment_id' => $outcome['shipment']?->id,
            'shipment_status' => $outcome['shipment']?->status,
            'tracking_code' => $outcome['shipment']?->tracking_code,
        ], 200);
    }
}
