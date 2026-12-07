<?php

namespace Modules\Sale\Contracts;

use Illuminate\Http\Request;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\Shipment;
use Modules\Sale\Support\IncomingShipmentWebhook;
use Modules\Sale\Support\ShipmentProviderResult;
use Modules\Sale\Support\ShippingQuoteResult;

interface ShippingProvider
{
    /**
     * @param array<string, mixed> $options
     */
    public function quote(Sale $sale, array $options = []): ShippingQuoteResult;

    /**
     * @param array<string, mixed> $options
     */
    public function createShipment(Sale $sale, array $options = []): ShipmentProviderResult;

    public function cancel(Shipment $shipment, string $reason = ''): ShipmentProviderResult;

    public function track(Shipment $shipment): ShipmentProviderResult;

    public function parseWebhook(Request $request): IncomingShipmentWebhook;
}
