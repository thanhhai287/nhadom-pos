<?php

namespace Modules\Sale\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\People\Entities\Customer;
use Modules\People\Services\LoyaltyService;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\CostingService;
use Modules\Product\Services\PricingService;
use Modules\Product\Services\StockService;
use Modules\Sale\Entities\Promotion;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Entities\SalePromotion;
use Modules\Sale\Entities\Voucher;
use Modules\Sale\Entities\VoucherUsage;
use Modules\Setting\Entities\Setting;

class SaleService
{
    public const PAYMENT_METHODS = [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank Transfer',
        'card' => 'Card',
        'ewallet' => 'E-Wallet',
        'points' => 'Points',
    ];

    private ?int $lastComputedTotalVnd = null;

    public function getLastComputedTotalVnd(): ?int
    {
        return $this->lastComputedTotalVnd;
    }

    /**
     * Execute a POS checkout safely inside a database transaction with row locking.
     * All monetary inputs/calculations use whole VND integers and write × 100 to DB.
     */
    public function checkout(array $data, User $user): Sale
    {
        $this->lastComputedTotalVnd = null;
        $clientUuid = $data['client_uuid'] ?? null;

        if ($clientUuid !== null) {
            $existing = Sale::query()->where('client_uuid', $clientUuid)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $offlineSoldAt = $this->resolveOfflineSoldAt($data);
        $createdNewSale = false;

        try {
            $completedSale = DB::transaction(function () use ($data, $user, $clientUuid, $offlineSoldAt, &$createdNewSale) {
                $createdNewSale = false;

                // Lock order (deadlock-safe, shared with other flows): customer → products/stock →
                // promotions/vouchers → cash account. The customer row is locked FIRST, before any
                // consistent (non-locking) read in this transaction, so the REPEATABLE READ snapshot
                // used by the debt / credit-limit check is taken only after concurrent credit sales
                // for the same customer have committed.
                $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : 1;
                $customer = $customerId === 1
                    ? Customer::with('group')->findOrFail($customerId)
                    : Customer::with('group')->whereKey($customerId)->lockForUpdate()->firstOrFail();

                $items = $data['items'];
                $productIds = collect($items)
                    ->pluck('product_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                $products = Product::without(['media'])
                    ->whereIn('id', $productIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $missingIds = array_diff($productIds, $products->keys()->all());
                if (!empty($missingIds)) {
                    throw ValidationException::withMessages([
                        'items' => ['Một hoặc nhiều sản phẩm trong giỏ hàng không tồn tại.'],
                    ]);
                }

                // Idempotent replay check AFTER the row locks above (a concurrent duplicate request for
                // the same cart waits on those locks). Deliberately a plain read: a locking read on a
                // non-existent client_uuid would take an InnoDB gap lock and deadlock concurrent
                // checkouts on insert. Remaining races are resolved by the unique index (see catch).
                if ($clientUuid !== null) {
                    $existingInTx = Sale::query()->where('client_uuid', $clientUuid)->first();
                    if ($existingInTx !== null) {
                        return $existingInTx;
                    }
                }

                $unitsByProduct = ProductUnit::query()
                    ->whereIn('product_id', $productIds)
                    ->orderBy('ratio')
                    ->orderBy('id')
                    ->get()
                    ->groupBy('product_id');

                $variantsByProduct = ProductVariant::query()
                    ->whereIn('product_id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->groupBy('product_id');

                $variantsMap = $variantsByProduct->flatten(1)->keyBy('id');

                $resolvedLineUnits = [];
                $resolvedLineVariants = [];
                $requestedQtyByProduct = [];
                $requestedQtyByVariant = [];

                foreach (array_values($items) as $index => $item) {
                    $pid = (int) $item['product_id'];
                    $qty = (int) $item['quantity'];
                    /** @var Product $product */
                    $product = $products->get($pid);
                    $productUnits = $unitsByProduct->get($pid, collect());
                    $productVariants = $variantsByProduct->get($pid, collect());
                    $activeProductVariants = $productVariants->where('is_active', true);

                    /** @var ProductUnit|null $resolvedUnit */
                    $resolvedUnit = null;
                    if (!empty($item['product_unit_id'])) {
                        $unitId = (int) $item['product_unit_id'];
                        $resolvedUnit = $productUnits->firstWhere('id', $unitId);
                        if ($resolvedUnit === null) {
                            throw ValidationException::withMessages([
                                "items.{$index}.product_unit_id" => ['Đơn vị tính đã chọn không hợp lệ hoặc không thuộc sản phẩm này.'],
                            ]);
                        }
                    } else {
                        $resolvedUnit = $productUnits->firstWhere('ratio', 1);
                    }

                    /** @var ProductVariant|null $resolvedVariant */
                    $resolvedVariant = null;
                    if (!empty($item['variant_id'])) {
                        $vid = (int) $item['variant_id'];
                        $resolvedVariant = $activeProductVariants->firstWhere('id', $vid);
                        if ($resolvedVariant === null) {
                            throw ValidationException::withMessages([
                                "items.{$index}.variant_id" => ['Biến thể sản phẩm đã chọn không hợp lệ hoặc đã ngừng kinh doanh.'],
                            ]);
                        }
                    } elseif ($activeProductVariants->isNotEmpty()) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_id" => [
                                sprintf('Sản phẩm "%s" có nhiều biến thể, vui lòng chọn biến thể cụ thể.', $product->product_name),
                            ],
                        ]);
                    }

                    $unitRatio = $resolvedUnit ? max(1, (int) $resolvedUnit->ratio) : 1;
                    $unitName = $resolvedUnit
                        ? (string) $resolvedUnit->unit_name
                        : trim((string) ($product->product_unit ?: 'Cái'));

                    $resolvedLineUnits[$index] = [
                        'unit' => $resolvedUnit,
                        'product_unit_id' => $resolvedUnit?->id,
                        'unit_name' => $unitName !== '' ? $unitName : 'Cái',
                        'unit_ratio' => $unitRatio,
                    ];

                    $resolvedLineVariants[$index] = $resolvedVariant;

                    if ($resolvedVariant !== null) {
                        $requestedQtyByVariant[$resolvedVariant->id] = ($requestedQtyByVariant[$resolvedVariant->id] ?? 0) + ($qty * $unitRatio);
                    } else {
                        $requestedQtyByProduct[$pid] = ($requestedQtyByProduct[$pid] ?? 0) + ($qty * $unitRatio);
                    }
                }

                $setting = Setting::without(['currency'])->first();
                $allowNegativeStock = $setting ? (bool) ($setting->allow_negative_stock ?? true) : true;
                $requireShift = $setting ? (bool) ($setting->require_shift ?? false) : false;

                $cashShiftService = app(CashShiftService::class);
                // Offline-synced sale: attribute to the seller's shift that was open when the sale was made.
                $openShift = $offlineSoldAt !== null
                    ? $cashShiftService->findShiftOpenAt($user, $offlineSoldAt)
                    : null;
                if ($openShift === null) {
                    $openShift = $cashShiftService->getOpenShiftForUser($user);
                }
                if ($requireShift && $openShift === null) {
                    throw ValidationException::withMessages([
                        'shift' => ['Cửa hàng yêu cầu mở ca bán hàng trước khi thanh toán. Vui lòng mở ca làm việc.'],
                    ]);
                }

                $pricingService = app(PricingService::class);
                $costingService = app(CostingService::class);
                $effectivePriceLists = $pricingService->getEffectivePriceLists();

                $canDiscount = Gate::forUser($user)->allows('pos_discount');
                $preparedLines = [];
                $engineCartLines = [];
                $itemsSubtotalVnd = 0;
                $manualLineDiscountTotalVnd = 0;

                foreach (array_values($items) as $index => $item) {
                    /** @var Product $product */
                    $product = $products->get((int) $item['product_id']);
                    $quantity = (int) $item['quantity'];
                    $unitMeta = $resolvedLineUnits[$index];
                    /** @var ProductUnit|null $resolvedUnit */
                    $resolvedUnit = $unitMeta['unit'];
                    /** @var ProductVariant|null $resolvedVariant */
                    $resolvedVariant = $resolvedLineVariants[$index] ?? null;

                    $priceQuote = $pricingService->resolveLinePrice(
                        product: $product,
                        quantity: $quantity,
                        customer: $customer,
                        unit: $resolvedUnit,
                        variant: $resolvedVariant,
                        preloadedLists: $effectivePriceLists
                    );

                    $basePriceVnd = $priceQuote['base_price'];
                    $unitPriceVnd = $priceQuote['unit_price'];
                    $lineUnitCostVnd = $costingService->resolveLineCostAtSaleTime(
                        $product,
                        $resolvedVariant,
                        (int) $unitMeta['unit_ratio']
                    );

                    $catalogDiscountDiffVnd = max(0, $basePriceVnd - $unitPriceVnd);
                    $lineGrossVnd = $unitPriceVnd * $quantity;

                    $lineDiscountType = null;
                    $lineDiscountPercentage = 0;
                    $lineDiscountVnd = 0;

                    if (isset($item['discount']) && is_array($item['discount'])) {
                        $rawType = (string) ($item['discount']['type'] ?? 'amount');
                        $rawValue = (float) ($item['discount']['value'] ?? 0);

                        if ($rawValue < 0) {
                            throw ValidationException::withMessages([
                                "items.{$index}.discount.value" => ['Chiết khấu dòng hàng không được nhỏ hơn 0.'],
                            ]);
                        }

                        if ($rawType === 'percent' && $rawValue > 100) {
                            throw ValidationException::withMessages([
                                "items.{$index}.discount.value" => ['Chiết khấu phần trăm của dòng hàng chỉ được từ 0 đến 100%.'],
                            ]);
                        }

                        if ($rawValue > 0) {
                            if (!$canDiscount) {
                                throw ValidationException::withMessages([
                                    'discount' => ['Bạn không có quyền áp dụng chiết khấu trên đơn hàng POS.'],
                                ]);
                            }

                            $lineDiscountType = $rawType === 'percent' ? 'percent' : 'amount';

                            if ($lineDiscountType === 'percent') {
                                $lineDiscountPercentage = (int) round($rawValue);
                                $lineDiscountVnd = (int) round($lineGrossVnd * $rawValue / 100);
                            } else {
                                $lineDiscountVnd = (int) round($rawValue);
                                if ($lineDiscountVnd > $lineGrossVnd) {
                                    throw ValidationException::withMessages([
                                        "items.{$index}.discount.value" => [
                                            sprintf(
                                                'Chiết khấu dòng hàng (%s ₫) không được vượt quá thành tiền dòng (%s ₫).',
                                                number_format($lineDiscountVnd, 0, ',', '.'),
                                                number_format($lineGrossVnd, 0, ',', '.')
                                            ),
                                        ],
                                    ]);
                                }
                            }
                        }
                    }

                    $subTotalVnd = $lineGrossVnd - $lineDiscountVnd;

                    if ($lineDiscountVnd > 0) {
                        $storedProductDiscountVnd = $lineDiscountVnd;
                        $discountType = $lineDiscountType === 'percent' ? 'percentage' : 'fixed';
                    } else {
                        $storedProductDiscountVnd = $catalogDiscountDiffVnd;
                        $discountType = ((int) $product->product_is_discount === 1 && (int) $product->product_discount_percentage > 0)
                            ? 'percentage'
                            : 'fixed';
                    }

                    $note = isset($item['note']) ? trim((string) $item['note']) : null;
                    if ($note === '') {
                        $note = null;
                    }

                    $preparedLines[] = [
                        'product_id' => $product->id,
                        'product_name' => $product->product_name,
                        'product_code' => $resolvedVariant !== null
                            ? (string) $resolvedVariant->sku
                            : (string) ($product->product_code ?? ''),
                        'product_unit_id' => $unitMeta['product_unit_id'],
                        'unit_name' => $unitMeta['unit_name'],
                        'unit_ratio' => $unitMeta['unit_ratio'],
                        'variant_id' => $resolvedVariant?->id,
                        'variant_label' => $resolvedVariant?->variant_label,
                        'quantity' => $quantity,
                        'price' => $basePriceVnd * 100,
                        'unit_price' => $unitPriceVnd * 100,
                        'cost_price' => $lineUnitCostVnd * 100,
                        'sub_total' => $subTotalVnd * 100,
                        'product_discount_amount' => $storedProductDiscountVnd * 100,
                        'product_discount_type' => $discountType,
                        'line_discount_type' => $lineDiscountType,
                        'line_discount_percentage' => $lineDiscountPercentage,
                        'line_discount_amount' => $lineDiscountVnd * 100,
                        'product_tax_amount' => 0,
                        'is_gift' => false,
                        'promotion_id' => null,
                        'note' => $note,
                    ];

                    $engineCartLines[] = [
                        'product_id' => (int) $product->id,
                        'category_id' => (int) ($product->category_id ?? 0),
                        'variant_id' => $resolvedVariant?->id,
                        'product_unit_id' => $unitMeta['product_unit_id'],
                        'unit_ratio' => (int) $unitMeta['unit_ratio'],
                        'quantity' => $quantity,
                        'unit_price' => $unitPriceVnd,
                        'line_subtotal' => $subTotalVnd,
                    ];

                    $itemsSubtotalVnd += $subTotalVnd;
                    $manualLineDiscountTotalVnd += $lineDiscountVnd;
                }

                $manualOrderDiscountPercentage = 0;
                $manualOrderDiscountVnd = 0;

                if (isset($data['order_discount']) && is_array($data['order_discount'])) {
                    $rawOrderType = (string) ($data['order_discount']['type'] ?? 'amount');
                    $rawOrderValue = (float) ($data['order_discount']['value'] ?? 0);

                    if ($rawOrderValue < 0) {
                        throw ValidationException::withMessages([
                            'order_discount.value' => ['Chiết khấu đơn hàng không được nhỏ hơn 0.'],
                        ]);
                    }

                    if ($rawOrderType === 'percent' && $rawOrderValue > 100) {
                        throw ValidationException::withMessages([
                            'order_discount.value' => ['Chiết khấu phần trăm của đơn hàng chỉ được từ 0 đến 100%.'],
                        ]);
                    }

                    if ($rawOrderValue > 0) {
                        if (!$canDiscount) {
                            throw ValidationException::withMessages([
                                'discount' => ['Bạn không có quyền áp dụng chiết khấu cho đơn hàng.'],
                            ]);
                        }

                        if ($rawOrderType === 'percent') {
                            $manualOrderDiscountPercentage = (int) round($rawOrderValue);
                            $manualOrderDiscountVnd = (int) round($itemsSubtotalVnd * $rawOrderValue / 100);
                        } else {
                            $manualOrderDiscountVnd = (int) round($rawOrderValue);
                            if ($manualOrderDiscountVnd > $itemsSubtotalVnd) {
                                throw ValidationException::withMessages([
                                    'order_discount.value' => [
                                        sprintf(
                                            'Chiết khấu đơn hàng (%s ₫) không được vượt quá tổng tiền hàng (%s ₫).',
                                            number_format($manualOrderDiscountVnd, 0, ',', '.'),
                                            number_format($itemsSubtotalVnd, 0, ',', '.')
                                        ),
                                    ],
                                ]);
                            }
                        }
                    }
                }

                $groupDiscountPercent = ((int) $customer->id !== 1 && $customer->group)
                    ? max(0, min(100, (int) ($customer->group->default_discount_percent ?? 0)))
                    : 0;
                $groupDiscountVnd = $groupDiscountPercent > 0
                    ? (int) round($itemsSubtotalVnd * $groupDiscountPercent / 100)
                    : 0;

                if ($manualOrderDiscountVnd > 0 && $manualOrderDiscountVnd >= $groupDiscountVnd) {
                    $baseOrderDiscountPercentage = $manualOrderDiscountPercentage;
                    $baseOrderDiscountVnd = $manualOrderDiscountVnd;
                } elseif ($groupDiscountVnd > 0) {
                    $baseOrderDiscountPercentage = $groupDiscountPercent;
                    $baseOrderDiscountVnd = $groupDiscountVnd;
                } else {
                    $baseOrderDiscountPercentage = 0;
                    $baseOrderDiscountVnd = 0;
                }

                $remainingBeforePromosVnd = max(0, $itemsSubtotalVnd - $baseOrderDiscountVnd);

                // T25: Lock candidate promotions and evaluate through pure PHP PromotionEngine
                $hasExplicitPromotionIds = array_key_exists('promotion_ids', $data) && is_array($data['promotion_ids']);
                $requestedPromotionIds = $hasExplicitPromotionIds
                    ? array_values(array_unique(array_map('intval', $data['promotion_ids'])))
                    : null;

                $lockedPromotions = collect();
                if (Schema::hasTable('promotions')) {
                    if ($requestedPromotionIds !== null) {
                        if (!empty($requestedPromotionIds)) {
                            $sortedPromoIds = $requestedPromotionIds;
                            sort($sortedPromoIds);
                            $lockedPromotions = Promotion::query()
                                ->whereIn('id', $sortedPromoIds)
                                ->orderBy('id')
                                ->lockForUpdate()
                                ->get();

                            $foundPromoIds = $lockedPromotions->pluck('id')->map(static fn ($id) => (int) $id)->all();
                            $missingPromoIds = array_diff($sortedPromoIds, $foundPromoIds);
                            if (!empty($missingPromoIds)) {
                                throw ValidationException::withMessages([
                                    'promotions' => ['Một hoặc nhiều chương trình khuyến mãi đã chọn không tồn tại.'],
                                ]);
                            }
                        }
                    } else {
                        $lockedPromotions = Promotion::query()
                            ->where('is_active', true)
                            ->where('auto_apply', true)
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->get();
                    }
                }

                $promotionService = app(PromotionService::class);
                $promotionEngine = app(PromotionEngine::class);
                $builtPromos = $promotionService->buildDefinitionsFromModels($lockedPromotions);
                $evaluatedAt = CarbonImmutable::now();

                $promoEval = $promotionEngine->evaluate(
                    cartLines: $engineCartLines,
                    customerContext: [
                        'customer_id' => (int) $customer->id,
                        'customer_group_id' => $customer->customer_group_id ? (int) $customer->customer_group_id : null,
                        'is_walk_in' => (int) $customer->id === 1,
                    ],
                    evaluatedAt: $evaluatedAt,
                    promotionDefinitions: $builtPromos['definitions'],
                    selectedPromotionIds: $requestedPromotionIds,
                    giftMarketPrices: $builtPromos['gift_prices'],
                    maxDiscountCapVnd: $remainingBeforePromosVnd
                );

                if ($requestedPromotionIds !== null && !empty($requestedPromotionIds)) {
                    $promoErrors = [];
                    foreach ($requestedPromotionIds as $reqPromoId) {
                        if (isset($promoEval['ineligible_reasons'][$reqPromoId])) {
                            $promoErrors[] = $promoEval['ineligible_reasons'][$reqPromoId];
                        }
                    }
                    if (!empty($promoErrors)) {
                        throw ValidationException::withMessages([
                            'promotions' => $promoErrors,
                        ]);
                    }
                }

                // T26: Lock and validate Voucher via PromotionEngine inside transaction
                $rawVoucherCode = isset($data['voucher_code']) ? trim((string) $data['voucher_code']) : '';
                /** @var Voucher|null $lockedVoucher */
                $lockedVoucher = null;
                $voucherDiscountVnd = 0;

                if ($rawVoucherCode !== '') {
                    if (!Schema::hasTable('vouchers')) {
                        throw ValidationException::withMessages([
                            'voucher_code' => ['Hệ thống mã giảm giá chưa được kích hoạt.'],
                        ]);
                    }

                    $normalizedVoucherCode = \Illuminate\Support\Str::upper($rawVoucherCode);
                    $lockedVoucher = Voucher::query()
                        ->where('code', $normalizedVoucherCode)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedVoucher === null) {
                        throw ValidationException::withMessages([
                            'voucher_code' => [sprintf('Mã giảm giá "%s" không tồn tại.', $normalizedVoucherCode)],
                        ]);
                    }

                    $isWalkInCustomer = (int) $customer->id === 1;
                    $customerVoucherUses = (!$isWalkInCustomer && Schema::hasTable('voucher_usages'))
                        ? (int) VoucherUsage::query()
                            ->where('voucher_id', $lockedVoucher->id)
                            ->where('customer_id', $customer->id)
                            ->lockForUpdate()
                            ->count()
                        : 0;

                    $payableAfterPromosForVoucher = $lockedVoucher->is_stackable
                        ? max(0, $remainingBeforePromosVnd - (int) ($promoEval['total_discount_amount'] ?? 0))
                        : $remainingBeforePromosVnd;

                    $voucherEval = $promotionEngine->evaluateVoucher(
                        voucherDefinition: app(VoucherService::class)->toEngineDefinition($lockedVoucher),
                        orderSubtotalVnd: $itemsSubtotalVnd,
                        payableAfterPromotionsVnd: $payableAfterPromosForVoucher,
                        evaluatedAt: $evaluatedAt,
                        customerUsedCount: $customerVoucherUses,
                        isWalkInCustomer: $isWalkInCustomer
                    );

                    if (!$voucherEval['valid']) {
                        throw ValidationException::withMessages([
                            'voucher_code' => [$voucherEval['message'] ?? 'Mã giảm giá không đủ điều kiện áp dụng.'],
                        ]);
                    }

                    if (!$lockedVoucher->is_stackable) {
                        $promoEval['applied_promotions'] = [];
                        $promoEval['gift_items'] = [];
                        $promoEval['total_discount_amount'] = 0;
                    }

                    $voucherDiscountVnd = min($payableAfterPromosForVoucher, (int) $voucherEval['discount_amount']);
                }

                // Append buy_x_get_y free gift lines (unit_price = 0, sub_total = 0, still deducts stock!)
                if (!empty($promoEval['gift_items'])) {
                    $extraGiftPids = collect($promoEval['gift_items'])
                        ->pluck('product_id')
                        ->map(static fn ($id) => (int) $id)
                        ->filter(static fn (int $id) => $id > 0 && !$products->has($id))
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();

                    if (!empty($extraGiftPids)) {
                        $extraLockedProducts = Product::without(['media'])
                            ->whereIn('id', $extraGiftPids)
                            ->lockForUpdate()
                            ->get();
                        foreach ($extraLockedProducts as $extraProd) {
                            $products->put((int) $extraProd->id, $extraProd);
                        }

                        $extraUnits = ProductUnit::query()
                            ->whereIn('product_id', $extraGiftPids)
                            ->orderBy('ratio')
                            ->orderBy('id')
                            ->get()
                            ->groupBy('product_id');
                        foreach ($extraUnits as $epid => $eUnits) {
                            $unitsByProduct->put((int) $epid, $eUnits);
                        }

                        $extraVariants = ProductVariant::query()
                            ->whereIn('product_id', $extraGiftPids)
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->get()
                            ->groupBy('product_id');
                        foreach ($extraVariants as $epid => $eVars) {
                            $variantsByProduct->put((int) $epid, $eVars);
                            foreach ($eVars as $ev) {
                                $variantsMap->put((int) $ev->id, $ev);
                            }
                        }
                    }

                    foreach ($promoEval['gift_items'] as $giftItem) {
                        $giftPid = (int) ($giftItem['product_id'] ?? 0);
                        $giftQty = max(1, (int) ($giftItem['quantity'] ?? 1));
                        /** @var Product|null $giftProduct */
                        $giftProduct = $products->get($giftPid);
                        if ($giftProduct === null) {
                            throw ValidationException::withMessages([
                                'promotions' => ['Sản phẩm quà tặng trong chương trình khuyến mãi không tồn tại.'],
                            ]);
                        }

                        $giftProductUnits = $unitsByProduct->get($giftPid, collect());
                        /** @var ProductUnit|null $giftBaseUnit */
                        $giftBaseUnit = $giftProductUnits->firstWhere('ratio', 1);
                        $giftUnitName = $giftBaseUnit
                            ? (string) $giftBaseUnit->unit_name
                            : (trim((string) ($giftProduct->product_unit ?: 'Cái')) ?: 'Cái');

                        $giftActiveVariants = $variantsByProduct->get($giftPid, collect())->where('is_active', true);
                        /** @var ProductVariant|null $giftVariant */
                        $giftVariant = null;
                        if (!empty($giftItem['variant_id'])) {
                            $giftVariant = $giftActiveVariants->firstWhere('id', (int) $giftItem['variant_id']);
                            if ($giftVariant === null) {
                                throw ValidationException::withMessages([
                                    'promotions' => ['Biến thể sản phẩm quà tặng không hợp lệ hoặc đã ngừng kinh doanh.'],
                                ]);
                            }
                        } elseif ($giftActiveVariants->isNotEmpty()) {
                            $giftVariant = $giftActiveVariants->first();
                        }

                        if ($giftVariant !== null) {
                            $requestedQtyByVariant[$giftVariant->id] = ($requestedQtyByVariant[$giftVariant->id] ?? 0) + $giftQty;
                        } else {
                            $requestedQtyByProduct[$giftPid] = ($requestedQtyByProduct[$giftPid] ?? 0) + $giftQty;
                        }

                        $giftCostVnd = $costingService->resolveLineCostAtSaleTime($giftProduct, $giftVariant, 1);
                        $giftMarketPriceVnd = max(0, (int) ($giftItem['market_unit_price'] ?? round($giftProduct->product_price)));

                        $preparedLines[] = [
                            'product_id' => $giftProduct->id,
                            'product_name' => $giftProduct->product_name,
                            'product_code' => $giftVariant !== null
                                ? (string) $giftVariant->sku
                                : (string) ($giftProduct->product_code ?? ''),
                            'product_unit_id' => $giftBaseUnit?->id,
                            'unit_name' => $giftUnitName,
                            'unit_ratio' => 1,
                            'variant_id' => $giftVariant?->id,
                            'variant_label' => $giftVariant?->variant_label,
                            'quantity' => $giftQty,
                            'price' => $giftMarketPriceVnd * 100,
                            'unit_price' => 0,
                            'cost_price' => $giftCostVnd * 100,
                            'sub_total' => 0,
                            'product_discount_amount' => $giftMarketPriceVnd * 100,
                            'product_discount_type' => 'fixed',
                            'line_discount_type' => null,
                            'line_discount_percentage' => 0,
                            'line_discount_amount' => 0,
                            'product_tax_amount' => 0,
                            'is_gift' => true,
                            'promotion_id' => (int) $giftItem['promotion_id'],
                            'note' => 'Quà tặng KM: ' . $giftItem['promotion_name'],
                        ];
                    }
                }

                // Check stock sufficiency across ALL lines (purchased items + promotional gift items)
                $insufficientProducts = [];
                foreach ($requestedQtyByProduct as $pid => $requestedQty) {
                    /** @var Product $product */
                    $product = $products->get($pid);
                    if ((int) $product->product_quantity < $requestedQty) {
                        if (!$allowNegativeStock) {
                            $insufficientProducts[] = sprintf(
                                '%s (tồn %d, cần %d)',
                                $product->product_name,
                                (int) $product->product_quantity,
                                $requestedQty
                            );
                        } else {
                            Log::warning('POS checkout with negative stock allowed', [
                                'product_id' => $product->id,
                                'product_name' => $product->product_name,
                                'stock_before' => (int) $product->product_quantity,
                                'requested_quantity' => $requestedQty,
                                'user_id' => $user->id,
                            ]);
                        }
                    }
                }

                foreach ($requestedQtyByVariant as $vid => $requestedVarQty) {
                    /** @var ProductVariant $variant */
                    $variant = $variantsMap->get($vid);
                    /** @var Product $product */
                    $product = $products->get((int) $variant->product_id);
                    if ((int) $variant->quantity < $requestedVarQty) {
                        if (!$allowNegativeStock) {
                            $insufficientProducts[] = sprintf(
                                '%s - %s (tồn %d, cần %d)',
                                $product->product_name,
                                $variant->variant_label,
                                (int) $variant->quantity,
                                $requestedVarQty
                            );
                        } else {
                            Log::warning('POS checkout with negative variant stock allowed', [
                                'product_id' => $product->id,
                                'variant_id' => $variant->id,
                                'variant_label' => $variant->variant_label,
                                'stock_before' => (int) $variant->quantity,
                                'requested_quantity' => $requestedVarQty,
                                'user_id' => $user->id,
                            ]);
                        }
                    }
                }

                if (!empty($insufficientProducts)) {
                    throw ValidationException::withMessages([
                        'items' => ['Sản phẩm không đủ tồn kho: ' . implode(', ', $insufficientProducts) . '.'],
                    ]);
                }

                $promoDiscountVnd = (int) ($promoEval['total_discount_amount'] ?? 0);
                $orderDiscountVnd = min($itemsSubtotalVnd, $baseOrderDiscountVnd + $promoDiscountVnd + $voucherDiscountVnd);
                $orderDiscountPercentage = ($promoDiscountVnd > 0 || $voucherDiscountVnd > 0)
                    ? 0
                    : $baseOrderDiscountPercentage;

                $totalVnd = max(0, $itemsSubtotalVnd - $orderDiscountVnd);
                $this->lastComputedTotalVnd = $totalVnd;

                $paymentEntries = $this->normalizePayments($data);
                $nonCashTotalVnd = 0;
                $cashTenderedVnd = 0;
                $pointsPaymentVnd = 0;

                foreach ($paymentEntries as $entry) {
                    if ($entry['method'] === 'cash') {
                        $cashTenderedVnd += $entry['amount'];
                    } else {
                        $nonCashTotalVnd += $entry['amount'];
                        if ($entry['method'] === 'points') {
                            $pointsPaymentVnd += $entry['amount'];
                        }
                    }
                }

                $loyaltyService = app(LoyaltyService::class);
                $loyaltyConfig = $loyaltyService->resolveConfig($setting);
                $pointsRedeemed = 0;

                if ($pointsPaymentVnd > 0) {
                    if (!$loyaltyConfig['enabled']) {
                        throw ValidationException::withMessages([
                            'payments' => ['Tính năng thanh toán bằng điểm tích lũy hiện đang tắt.'],
                        ]);
                    }

                    if ((int) $customer->id === 1) {
                        throw ValidationException::withMessages([
                            'payments' => ['Khách lẻ không thể thanh toán bằng điểm tích lũy.'],
                        ]);
                    }

                    if ($pointsPaymentVnd > $totalVnd) {
                        throw ValidationException::withMessages([
                            'payments' => [
                                sprintf(
                                    'Số tiền thanh toán bằng điểm (%s ₫) không được vượt quá tổng tiền phải trả (%s ₫).',
                                    number_format($pointsPaymentVnd, 0, ',', '.'),
                                    number_format($totalVnd, 0, ',', '.')
                                ),
                            ],
                        ]);
                    }

                    $pointValueVnd = $loyaltyConfig['point_value'];
                    if ($pointsPaymentVnd % $pointValueVnd !== 0) {
                        throw ValidationException::withMessages([
                            'payments' => [
                                sprintf(
                                    'Số tiền thanh toán bằng điểm (%s ₫) phải là bội số của giá trị 1 điểm (%s ₫).',
                                    number_format($pointsPaymentVnd, 0, ',', '.'),
                                    number_format($pointValueVnd, 0, ',', '.')
                                ),
                            ],
                        ]);
                    }

                    $pointsRedeemed = intdiv($pointsPaymentVnd, $pointValueVnd);
                    $availableCustomerPoints = max(0, (int) ($customer->points ?? 0));

                    if ($pointsRedeemed > $availableCustomerPoints) {
                        throw ValidationException::withMessages([
                            'payments' => [
                                sprintf(
                                    'Khách hàng hiện chỉ có %d điểm (tối đa %s ₫), không đủ để dùng %d điểm.',
                                    $availableCustomerPoints,
                                    number_format($availableCustomerPoints * $pointValueVnd, 0, ',', '.'),
                                    $pointsRedeemed
                                ),
                            ],
                        ]);
                    }
                }

                if ($nonCashTotalVnd > $totalVnd) {
                    throw ValidationException::withMessages([
                        'payments' => [
                            sprintf(
                                'Tổng tiền chuyển khoản/thẻ/ví/điểm (%s ₫) không được vượt quá tổng phải trả (%s ₫).',
                                number_format($nonCashTotalVnd, 0, ',', '.'),
                                number_format($totalVnd, 0, ',', '.')
                            ),
                        ],
                    ]);
                }

                $remainingForCashVnd = $totalVnd - $nonCashTotalVnd;
                $changeVnd = max(0, $cashTenderedVnd - $remainingForCashVnd);
                $totalTenderedVnd = $nonCashTotalVnd + $cashTenderedVnd;
                $netPaidVnd = $totalTenderedVnd - $changeVnd;
                $dueVnd = max(0, $totalVnd - $netPaidVnd);

                $creditWarnings = [];
                if ($dueVnd > 0) {
                    if (!empty($data['is_offline_sync'])) {
                        throw ValidationException::withMessages([
                            'paid_amount' => [
                                sprintf(
                                    'Giá sản phẩm đã tăng khi đồng bộ ngoại tuyến: tổng cần thu %s ₫ nhưng tiền mặt khách đưa lúc bán là %s ₫ (thiếu %s ₫). Vui lòng xác nhận hoặc điều chỉnh đơn.',
                                    number_format($totalVnd, 0, ',', '.'),
                                    number_format($totalTenderedVnd, 0, ',', '.'),
                                    number_format($dueVnd, 0, ',', '.')
                                ),
                            ],
                        ]);
                    }

                    if (Gate::forUser($user)->denies('pos_sell_on_credit')) {
                        throw ValidationException::withMessages([
                            'paid_amount' => [
                                sprintf(
                                    'Số tiền khách trả (%s ₫) nhỏ hơn tổng cần thanh toán (%s ₫) và bạn không có quyền bán ghi nợ.',
                                    number_format($totalTenderedVnd, 0, ',', '.'),
                                    number_format($totalVnd, 0, ',', '.')
                                ),
                            ],
                        ]);
                    }

                    if ((int) $customer->id === 1) {
                        throw ValidationException::withMessages([
                            'paid_amount' => [
                                'Không thể bán ghi nợ cho Khách lẻ. Vui lòng chọn khách hàng cụ thể hoặc thu đủ số tiền cần thanh toán.',
                            ],
                        ]);
                    }

                    $creditCheck = app(\Modules\People\Services\DebtService::class)
                        ->evaluateCreditLimit($customer, $dueVnd, $setting);

                    if ($creditCheck['blocked']) {
                        throw ValidationException::withMessages([
                            'credit_limit' => $creditCheck['messages'],
                        ]);
                    }

                    if ($creditCheck['violated']) {
                        $creditWarnings = $creditCheck['messages'];
                    }
                }

                if ($dueVnd === 0) {
                    $paymentStatus = 'Paid';
                } elseif ($netPaidVnd > 0) {
                    $paymentStatus = 'Partial';
                } else {
                    $paymentStatus = 'Unpaid';
                }

                $paymentMethodLabel = $this->resolvePrimaryPaymentLabel($paymentEntries, $dueVnd);
                $paymentRef = make_pos_payment_ref($clientUuid);
                // Offline-synced sales are booked at the time they were actually sold (app timezone).
                $nowFormatted = ($offlineSoldAt ?? now())->format('Y-m-d H:i:s');

                $orderNote = isset($data['note']) ? trim((string) $data['note']) : null;
                if ($orderNote === '') {
                    $orderNote = null;
                }

                $hasAnyOrderOrLineDiscount = ($orderDiscountVnd > 0)
                    || ($manualLineDiscountTotalVnd > 0)
                    || !empty($promoEval['applied_promotions'])
                    || ($lockedVoucher !== null);
                $pointsEarned = $loyaltyService->calculateEarnedPoints(
                    totalVnd: $totalVnd,
                    pointsRedeemedAmountVnd: $pointsPaymentVnd,
                    hasDiscount: $hasAnyOrderOrLineDiscount,
                    setting: $setting,
                    customer: $customer
                );

                $saleCreatePayload = [
                    'date' => $nowFormatted,
                    'client_uuid' => $clientUuid,
                    'payment_ref' => $paymentRef,
                    'customer_id' => $customer->id,
                    'user_id' => $user->id,
                    'cash_shift_id' => $openShift?->id,
                    'customer_name' => $customer->customer_name,
                    'tax_percentage' => 0,
                    'tax_amount' => 0,
                    'discount_percentage' => $orderDiscountPercentage,
                    'discount_amount' => $orderDiscountVnd * 100,
                    'shipping_amount' => 0,
                    'total_amount' => $totalVnd * 100,
                    'paid_amount' => $totalTenderedVnd * 100,
                    'due_amount' => $dueVnd * 100,
                    'change_amount' => $changeVnd * 100,
                    'points_earned' => $pointsEarned,
                    'points_redeemed' => $pointsRedeemed,
                    'points_redeemed_amount' => $pointsPaymentVnd * 100,
                    'status' => 'Completed',
                    'payment_status' => $paymentStatus,
                    'payment_method' => $paymentMethodLabel,
                    'note' => $orderNote,
                ];

                if ($offlineSoldAt !== null) {
                    // Sales index / date filters use created_at; keep it consistent with the sale date.
                    $saleCreatePayload['created_at'] = $nowFormatted;
                }

                if (Schema::hasColumn('sales', 'buyer_tax_code')) {
                    $saleCreatePayload['buyer_tax_code'] = isset($data['buyer_tax_code']) && trim((string) $data['buyer_tax_code']) !== ''
                        ? trim((string) $data['buyer_tax_code'])
                        : null;
                    $saleCreatePayload['buyer_company_name'] = isset($data['buyer_company_name']) && trim((string) $data['buyer_company_name']) !== ''
                        ? trim((string) $data['buyer_company_name'])
                        : null;
                    $saleCreatePayload['buyer_company_address'] = isset($data['buyer_company_address']) && trim((string) $data['buyer_company_address']) !== ''
                        ? trim((string) $data['buyer_company_address'])
                        : null;
                    $saleCreatePayload['buyer_email'] = isset($data['buyer_email']) && trim((string) $data['buyer_email']) !== ''
                        ? trim((string) $data['buyer_email'])
                        : null;
                }

                $sale = Sale::create($saleCreatePayload);

                if ($pointsRedeemed > 0) {
                    $loyaltyService->redeemForSale($customer, $sale, $pointsRedeemed, $user);
                }

                if ($pointsEarned > 0) {
                    $loyaltyService->earnForSale($customer, $sale, $pointsEarned, $user);
                }

                if (!empty($promoEval['applied_promotions'])) {
                    foreach ($promoEval['applied_promotions'] as $appliedPromo) {
                        $appliedPromoId = (int) $appliedPromo['id'];
                        /** @var Promotion|null $lockedPromoModel */
                        $lockedPromoModel = $lockedPromotions->firstWhere('id', $appliedPromoId);
                        if ($lockedPromoModel !== null) {
                            if (
                                $lockedPromoModel->usage_limit !== null &&
                                (int) $lockedPromoModel->used_count >= (int) $lockedPromoModel->usage_limit
                            ) {
                                throw ValidationException::withMessages([
                                    'promotions' => [
                                        sprintf('Chương trình khuyến mãi "%s" vừa hết lượt áp dụng.', $lockedPromoModel->name),
                                    ],
                                ]);
                            }
                            $lockedPromoModel->increment('used_count');
                        }

                        SalePromotion::create([
                            'sale_id' => $sale->id,
                            'promotion_id' => $appliedPromoId,
                            'voucher_id' => null,
                            'name' => (string) $appliedPromo['name'],
                            'type' => (string) $appliedPromo['type'],
                            'discount_amount' => ((int) $appliedPromo['discount_amount']) * 100,
                            'meta' => $appliedPromo['meta'] ?? null,
                        ]);
                    }
                }

                if ($lockedVoucher !== null) {
                    if (
                        $lockedVoucher->usage_limit_total !== null &&
                        (int) $lockedVoucher->used_count >= (int) $lockedVoucher->usage_limit_total
                    ) {
                        throw ValidationException::withMessages([
                            'voucher_code' => ['Mã giảm giá đã hết lượt sử dụng.'],
                        ]);
                    }

                    $lockedVoucher->increment('used_count');

                    VoucherUsage::create([
                        'voucher_id' => $lockedVoucher->id,
                        'sale_id' => $sale->id,
                        'customer_id' => (int) $customer->id === 1 ? null : $customer->id,
                        'discount_amount' => $voucherDiscountVnd * 100,
                        'used_at' => $nowFormatted,
                    ]);

                    SalePromotion::create([
                        'sale_id' => $sale->id,
                        'promotion_id' => null,
                        'voucher_id' => $lockedVoucher->id,
                        'name' => sprintf('Voucher %s (%s)', $lockedVoucher->code, $lockedVoucher->name),
                        'type' => 'voucher',
                        'discount_amount' => $voucherDiscountVnd * 100,
                        'meta' => [
                            'code' => $lockedVoucher->code,
                            'discount_type' => $lockedVoucher->discount_type,
                            'discount_value' => (int) round($lockedVoucher->discount_value),
                        ],
                    ]);
                }

                foreach ($preparedLines as $line) {
                    $line['sale_id'] = $sale->id;
                    SaleDetails::create($line);
                }

                $stockService = app(StockService::class);
                foreach ($preparedLines as $line) {
                    /** @var Product $product */
                    $product = $products->get((int) $line['product_id']);
                    $lineVariantId = !empty($line['variant_id']) ? (int) $line['variant_id'] : null;
                    /** @var ProductVariant|null $lineVariant */
                    $lineVariant = $lineVariantId ? $variantsMap->get($lineVariantId) : null;
                    $lineRatio = max(1, (int) ($line['unit_ratio'] ?? 1));
                    $baseDeduction = ((int) $line['quantity']) * $lineRatio;
                    $variantSuffix = !empty($line['variant_label']) ? ' [' . $line['variant_label'] . ']' : '';
                    $unitNoteSuffix = $lineRatio > 1
                        ? sprintf(' (%d %s x%d)', (int) $line['quantity'], (string) $line['unit_name'], $lineRatio)
                        : sprintf(' (%d %s)', (int) $line['quantity'], (string) $line['unit_name']);
                    $resolvedCostVnd = $lineVariant !== null && (float) $lineVariant->cost > 0
                        ? (int) round($lineVariant->cost)
                        : (int) round($product->product_cost);

                    $stockNotePrefix = !empty($line['is_gift'])
                        ? 'Xuất hàng tặng KM đơn '
                        : 'Xuất bán POS đơn ';

                    $stockService->move(
                        product: $product,
                        quantityDelta: -$baseDeduction,
                        type: StockMovement::TYPE_SALE,
                        reference: $sale,
                        note: $stockNotePrefix . $sale->reference . $variantSuffix . $unitNoteSuffix,
                        unitCostVnd: $resolvedCostVnd,
                        userId: $user->id,
                        enforceStockCheck: true,
                        variantId: $lineVariantId
                    );
                }

                // Store net collected amount per SalePayment so SUM(SalePayment.amount) === total_amount - due_amount === paid_amount - change_amount
                $remainingNetCashToRecord = $cashTenderedVnd - $changeVnd;
                foreach ($paymentEntries as $entry) {
                    if ($entry['amount'] <= 0) {
                        continue;
                    }

                    $methodLabel = self::PAYMENT_METHODS[$entry['method']] ?? 'Cash';
                    if ($entry['method'] === 'cash') {
                        $netAmount = min($entry['amount'], $remainingNetCashToRecord);
                        $remainingNetCashToRecord -= $netAmount;
                    } else {
                        $netAmount = $entry['amount'];
                    }

                    if ($netAmount > 0) {
                        SalePayment::create([
                            'date' => $nowFormatted,
                            'reference' => 'INV/' . $sale->reference,
                            'amount' => $netAmount,
                            'sale_id' => $sale->id,
                            'payment_method' => $methodLabel,
                        ]);
                    }
                }

                $bankTransferPaidVnd = collect($paymentEntries)
                    ->where('method', 'bank_transfer')
                    ->sum('amount');

                app(BankReconciliationService::class)->reconcilePreArrivedForSale($sale, (int) $bankTransferPaidVnd);

                $freshSale = $sale->fresh();
                $freshSale->creditWarnings = $creditWarnings;
                $createdNewSale = true;

                return $freshSale;
            }, 3);

            $createdSaleSetting = Schema::hasTable('settings') ? Setting::without(['currency'])->first() : null;
            if (
                $createdNewSale
                && $createdSaleSetting !== null
                && (string) ($createdSaleSetting->einvoice_issue_mode ?? 'manual') === 'auto_on_checkout'
                && Schema::hasTable('e_invoices')
            ) {
                \Modules\Sale\Jobs\IssueEInvoiceJob::dispatch($completedSale->id);
            }

            return $completedSale;
        } catch (QueryException $e) {
            // Concurrent duplicate of the same client_uuid (unique violation, or a deadlock that
            // survived the retries): replay the sale that won the race instead of failing with 500.
            if ($clientUuid !== null) {
                $existing = Sale::query()->where('client_uuid', $clientUuid)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    /**
     * Delete a sale with a full, atomic reversal of its side effects:
     * stock (mirrors the sale's own stock-movement ledger, so units/variants/gifts and
     * never-deducted orders are handled exactly), loyalty points earned/redeemed, promotion and
     * voucher usage counters; cash vouchers are voided by the Cashbook `Sale::deleting` hook and
     * customer debt is re-synced by the People `Sale::deleted` hook.
     *
     * Refused (ValidationException) when the sale has sale returns, an issued / issuing /
     * cancelled / replaced e-invoice or a non-cancelled shipment.
     */
    public function deleteSale(Sale $sale, User $user): void
    {
        DB::transaction(function () use ($sale, $user): void {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            // Issued / issuing / cancelled / replaced e-invoices are legal or in-flight records and
            // e_invoices.sale_id is ON DELETE RESTRICT: such sales can never be deleted. Pending or
            // failed attempts carry no legal effect and are removed together with the sale.
            if (Schema::hasTable('e_invoices')) {
                $blockingInvoice = $lockedSale->eInvoices()
                    ->whereIn('status', ['issued', 'issuing', 'cancelled', 'replaced'])
                    ->lockForUpdate()
                    ->first();

                if ($blockingInvoice !== null) {
                    throw ValidationException::withMessages([
                        'e_invoice' => [match ((string) $blockingInvoice->status) {
                            'issued' => 'Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể xóa.',
                            'issuing' => 'Đơn bán hàng đang được phát hành hóa đơn điện tử nên tạm thời không thể xóa.',
                            default => 'Đơn bán hàng có hóa đơn điện tử đã hủy/thay thế (hồ sơ pháp lý phải lưu giữ) nên không thể xóa.',
                        }],
                    ]);
                }
            }

            if (Schema::hasTable('sale_returns') && DB::table('sale_returns')->where('sale_id', $lockedSale->id)->exists()) {
                throw ValidationException::withMessages([
                    'sale_returns' => ['Đơn bán hàng đã có phiếu trả hàng nên không thể xóa. Vui lòng xử lý các phiếu trả hàng trước.'],
                ]);
            }

            if (
                Schema::hasTable('shipments')
                && DB::table('shipments')->where('sale_id', $lockedSale->id)->where('status', '!=', 'cancelled')->exists()
            ) {
                throw ValidationException::withMessages([
                    'shipments' => ['Đơn bán hàng đang có vận đơn giao hàng nên không thể xóa. Vui lòng hủy vận đơn trước.'],
                ]);
            }

            // Lock order: customer → products/stock → promotions → vouchers (same as checkout).
            $customer = null;
            if ($lockedSale->customer_id && (int) $lockedSale->customer_id !== 1) {
                /** @var Customer|null $customer */
                $customer = Customer::query()->whereKey($lockedSale->customer_id)->lockForUpdate()->first();
            }

            // 1) Stock: reverse the net quantity this sale moved, per product/variant.
            $netMovements = StockMovement::query()
                ->where('reference_type', $lockedSale->getMorphClass())
                ->where('reference_id', $lockedSale->id)
                ->select('product_id', 'variant_id')
                ->selectRaw('SUM(quantity) as net_quantity')
                ->selectRaw('MAX(unit_cost) as max_unit_cost')
                ->groupBy('product_id', 'variant_id')
                ->orderBy('product_id')
                ->orderBy('variant_id')
                ->get();

            // Sales booked before the stock ledger existed have no movements and are not touched:
            // historically some of them (old /store-sale) never deducted stock at all.
            $stockService = app(StockService::class);
            $note = 'Hoàn kho do xóa đơn bán ' . $lockedSale->reference;

            foreach ($netMovements as $row) {
                $netQuantity = (int) $row->net_quantity;
                if ($netQuantity >= 0 || !$row->product_id || !Product::query()->whereKey($row->product_id)->exists()) {
                    continue;
                }
                if ($row->variant_id && !ProductVariant::query()->whereKey($row->variant_id)->exists()) {
                    continue;
                }

                $stockService->move(
                    product: (int) $row->product_id,
                    quantityDelta: -$netQuantity,
                    type: StockMovement::TYPE_SALE_RETURN,
                    reference: $lockedSale,
                    note: $note,
                    unitCostVnd: (int) round(((int) $row->max_unit_cost) / 100),
                    userId: $user->id,
                    enforceStockCheck: false,
                    variantId: $row->variant_id ? (int) $row->variant_id : null
                );
            }

            // 2) Loyalty: take back earned points, give back redeemed points.
            if ($customer !== null) {
                $loyaltyService = app(LoyaltyService::class);
                $loyaltyService->reverseEarnedForDeletedSale($customer, $lockedSale, $user);
                $loyaltyService->restoreRedeemedForDeletedSale($customer, $lockedSale, $user);
            }

            // 3) Promotion usage counters.
            if (Schema::hasTable('sale_promotions')) {
                $promotionUses = SalePromotion::query()
                    ->where('sale_id', $lockedSale->id)
                    ->whereNotNull('promotion_id')
                    ->selectRaw('promotion_id, COUNT(*) as uses')
                    ->groupBy('promotion_id')
                    ->pluck('uses', 'promotion_id');

                if ($promotionUses->isNotEmpty()) {
                    $promotions = Promotion::query()
                        ->whereIn('id', $promotionUses->keys()->all())
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();
                    foreach ($promotions as $promotion) {
                        $decrement = min((int) $promotion->used_count, (int) $promotionUses[$promotion->id]);
                        if ($decrement > 0) {
                            $promotion->decrement('used_count', $decrement);
                        }
                    }
                }
            }

            // 4) Voucher usage counters (usage rows cascade with the sale).
            if (Schema::hasTable('voucher_usages')) {
                $voucherUses = VoucherUsage::query()
                    ->where('sale_id', $lockedSale->id)
                    ->selectRaw('voucher_id, COUNT(*) as uses')
                    ->groupBy('voucher_id')
                    ->pluck('uses', 'voucher_id');

                if ($voucherUses->isNotEmpty()) {
                    $vouchers = Voucher::query()
                        ->whereIn('id', $voucherUses->keys()->all())
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();
                    foreach ($vouchers as $voucher) {
                        $decrement = min((int) $voucher->used_count, (int) $voucherUses[$voucher->id]);
                        if ($decrement > 0) {
                            $voucher->decrement('used_count', $decrement);
                        }
                    }
                }
            }

            // 5) Remove non-legal e-invoice attempts (pending / failed) that would block the RESTRICT FK.
            if (Schema::hasTable('e_invoices')) {
                $lockedSale->eInvoices()->whereIn('status', ['pending', 'failed'])->delete();
            }

            // 5b) Bank transfers matched to this sale go back to the unmatched queue (money was received;
            //     staff can re-assign it), instead of staying "processed" with no sale.
            if (Schema::hasTable('bank_transactions')) {
                DB::table('bank_transactions')
                    ->where('matched_sale_id', $lockedSale->id)
                    ->update(['matched_sale_id' => null, 'processed_at' => null, 'updated_at' => now()]);
            }

            // 6) Delete: Cashbook hook voids receipts of the sale & its payments; lines, payments,
            //    sale_promotions and voucher_usages cascade; People hook re-syncs customer debt.
            $lockedSale->delete();
        });
    }

    /**
     * Resolve the real sale time of an offline-queued sale (client clock, ISO-8601 with offset).
     * Accepted only within [now - 7 days, now + 5 minutes]; otherwise null (booked at sync time).
     */
    private function resolveOfflineSoldAt(array $data): ?CarbonImmutable
    {
        if (empty($data['is_offline_sync']) || empty($data['offline_sold_at']) || !is_string($data['offline_sold_at'])) {
            return null;
        }

        try {
            $soldAt = CarbonImmutable::parse($data['offline_sold_at'])
                ->setTimezone((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));
        } catch (\Throwable) {
            return null;
        }

        $now = CarbonImmutable::now();
        if ($soldAt->lt($now->subDays(7)) || $soldAt->gt($now->addMinutes(5))) {
            return null;
        }

        // Small forward clock skew is tolerated but never books a sale in the future.
        return $soldAt->gt($now) ? $now : $soldAt;
    }

    /**
     * @return array<int, array{method: string, amount: int}>
     */
    private function normalizePayments(array $data): array
    {
        if (array_key_exists('payments', $data) && is_array($data['payments'])) {
            $normalized = [];
            foreach ($data['payments'] as $entry) {
                $method = (string) ($entry['method'] ?? 'cash');
                $amount = (int) round((float) ($entry['amount'] ?? 0));
                $normalized[] = [
                    'method' => $method,
                    'amount' => max(0, $amount),
                ];
            }
            return $normalized;
        }

        $legacyMethod = (string) ($data['payment_method'] ?? 'cash');
        $legacyAmount = (int) round((float) ($data['paid_amount'] ?? 0));

        return [
            [
                'method' => $legacyMethod,
                'amount' => max(0, $legacyAmount),
            ],
        ];
    }

    /**
     * @param array<int, array{method: string, amount: int}> $paymentEntries
     */
    private function resolvePrimaryPaymentLabel(array $paymentEntries, int $dueVnd): string
    {
        $positiveMethods = [];
        foreach ($paymentEntries as $entry) {
            if ($entry['amount'] > 0) {
                $label = self::PAYMENT_METHODS[$entry['method']] ?? 'Cash';
                $positiveMethods[$label] = true;
            }
        }

        $distinctLabels = array_keys($positiveMethods);
        if (count($distinctLabels) === 1) {
            return $distinctLabels[0];
        }

        if (count($distinctLabels) > 1) {
            return 'Multiple';
        }

        if ($dueVnd > 0) {
            return 'Credit';
        }

        if (!empty($paymentEntries)) {
            $firstMethod = $paymentEntries[0]['method'];
            return self::PAYMENT_METHODS[$firstMethod] ?? 'Cash';
        }

        return 'Cash';
    }
}
