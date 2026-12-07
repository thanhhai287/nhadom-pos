<?php

namespace Modules\Sale\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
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
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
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

    /**
     * Execute a POS checkout safely inside a database transaction with row locking.
     * All monetary inputs/calculations use whole VND integers and write × 100 to DB.
     */
    public function checkout(array $data, User $user): Sale
    {
        $clientUuid = $data['client_uuid'] ?? null;

        if ($clientUuid !== null) {
            $existing = Sale::query()->where('client_uuid', $clientUuid)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($data, $user, $clientUuid) {
                if ($clientUuid !== null) {
                    $existingInTx = Sale::query()->where('client_uuid', $clientUuid)->lockForUpdate()->first();
                    if ($existingInTx !== null) {
                        return $existingInTx;
                    }
                }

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

                $openShift = app(CashShiftService::class)->getOpenShiftForUser($user);
                if ($requireShift && $openShift === null) {
                    throw ValidationException::withMessages([
                        'shift' => ['Cửa hàng yêu cầu mở ca bán hàng trước khi thanh toán. Vui lòng mở ca làm việc.'],
                    ]);
                }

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

                $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : 1;
                $customer = (int) $customerId === 1
                    ? Customer::with('group')->findOrFail($customerId)
                    : Customer::with('group')->whereKey($customerId)->lockForUpdate()->firstOrFail();

                $pricingService = app(PricingService::class);
                $costingService = app(CostingService::class);
                $effectivePriceLists = $pricingService->getEffectivePriceLists();

                $canDiscount = Gate::forUser($user)->allows('pos_discount');
                $preparedLines = [];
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
                        'note' => $note,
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
                    $orderDiscountPercentage = $manualOrderDiscountPercentage;
                    $orderDiscountVnd = $manualOrderDiscountVnd;
                } elseif ($groupDiscountVnd > 0) {
                    $orderDiscountPercentage = $groupDiscountPercent;
                    $orderDiscountVnd = $groupDiscountVnd;
                } else {
                    $orderDiscountPercentage = 0;
                    $orderDiscountVnd = 0;
                }

                $totalVnd = max(0, $itemsSubtotalVnd - $orderDiscountVnd);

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
                $nowFormatted = now()->format('Y-m-d H:i:s');

                $orderNote = isset($data['note']) ? trim((string) $data['note']) : null;
                if ($orderNote === '') {
                    $orderNote = null;
                }

                $hasAnyOrderOrLineDiscount = ($orderDiscountVnd > 0) || ($manualLineDiscountTotalVnd > 0);
                $pointsEarned = $loyaltyService->calculateEarnedPoints(
                    totalVnd: $totalVnd,
                    pointsRedeemedAmountVnd: $pointsPaymentVnd,
                    hasDiscount: $hasAnyOrderOrLineDiscount,
                    setting: $setting,
                    customer: $customer
                );

                $sale = Sale::create([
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
                ]);

                if ($pointsRedeemed > 0) {
                    $loyaltyService->redeemForSale($customer, $sale, $pointsRedeemed, $user);
                }

                if ($pointsEarned > 0) {
                    $loyaltyService->earnForSale($customer, $sale, $pointsEarned, $user);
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

                    $stockService->move(
                        product: $product,
                        quantityDelta: -$baseDeduction,
                        type: StockMovement::TYPE_SALE,
                        reference: $sale,
                        note: 'Xuất bán POS đơn ' . $sale->reference . $variantSuffix . $unitNoteSuffix,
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

                return $freshSale;
            });
        } catch (QueryException $e) {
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
