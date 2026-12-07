<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Product\Services\PricingService;
use Modules\Sale\Services\PosCatalogService;
use Modules\Sale\Services\PromotionService;

class PosCatalogController extends Controller
{
    public function __construct(
        private readonly PosCatalogService $catalogService,
        private readonly PricingService $pricingService,
        private readonly PromotionService $promotionService
    ) {
    }

    public function products(): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        return response()->json([
            'data' => $this->catalogService->getProducts(),
        ]);
    }

    public function categories(): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        return response()->json([
            'data' => $this->catalogService->getCategories(),
        ]);
    }

    public function priceLists(): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        return response()->json([
            'data' => $this->pricingService->getPosPriceListsPayload(),
        ]);
    }

    public function promotions(): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        return response()->json([
            'data' => $this->promotionService->getPosPromotionsPayload(),
        ]);
    }

    public function quotePricing(Request $request): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'items' => ['required', 'array'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'data' => $this->pricingService->quoteCart(
                (array) $validated['items'],
                !empty($validated['customer_id']) ? (int) $validated['customer_id'] : null
            ),
        ]);
    }
}
