<?php

namespace Modules\Sale\Services;

use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;
use Modules\People\Services\PhoneNormalizer;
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

class OnlineOrderService
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly PricingService $pricingService,
        private readonly CostingService $costingService,
        private readonly CashbookService $cashbookService
    ) {
    }

    /**
     * Count pending online orders awaiting staff confirmation.
     */
    public function countPendingOrders(): int
    {
        if (!Schema::hasTable('sales') || !Schema::hasColumn('sales', 'channel')) {
            return 0;
        }

        return (int) Sale::query()
            ->where('channel', Sale::CHANNEL_ONLINE)
            ->where('status', Sale::STATUS_PENDING)
            ->count();
    }

    /**
     * Place a public online order from /shop.
     * Invariants:
     * - Rejects spam honeypot (`website_url`).
     * - Normalizes Vietnamese phone via PhoneNormalizer.
     * - Validates 2-tier Province -> Ward relationship.
     * - Recomputes 100% of prices from DB; rejects products with `is_online = false`.
     * - Creates Sale with `channel = 'online'`, `status = 'Pending'`, `stock_deducted_at = null` (DOES NOT deduct stock).
     *
     * @param array<string, mixed> $data
     */
    public function placeOrder(array $data): Sale
    {
        $honeypot = trim((string) ($data['website_url'] ?? ''));
        if ($honeypot !== '') {
            throw ValidationException::withMessages([
                'website_url' => ['Yêu cầu đặt hàng không hợp lệ.'],
            ]);
        }

        $receiverName = trim((string) ($data['customer_name'] ?? ''));
        if ($receiverName === '') {
            throw ValidationException::withMessages([
                'customer_name' => ['Vui lòng nhập họ và tên người nhận.'],
            ]);
        }

        $normalizedPhone = PhoneNormalizer::normalizeOrFail(
            isset($data['customer_phone']) ? (string) $data['customer_phone'] : null,
            'customer_phone'
        );

        $provinceCode = trim((string) ($data['province_code'] ?? ''));
        $wardCode = trim((string) ($data['ward_code'] ?? ''));
        $addressDetail = trim((string) ($data['address_detail'] ?? ''));

        if ($addressDetail === '') {
            throw ValidationException::withMessages([
                'address_detail' => ['Vui lòng nhập số nhà, tên đường hoặc thôn/xóm.'],
            ]);
        }

        $province = Province::query()->where('code', $provinceCode)->first();
        if ($province === null) {
            throw ValidationException::withMessages([
                'province_code' => ['Tỉnh/Thành phố đã chọn không hợp lệ.'],
            ]);
        }

        $ward = Ward::query()
            ->where('code', $wardCode)
            ->where('province_code', $province->code)
            ->first();

        if ($ward === null) {
            throw ValidationException::withMessages([
                'ward_code' => ['Xã/Phường đã chọn không hợp lệ hoặc không thuộc Tỉnh/Thành phố này.'],
            ]);
        }

        $rawItems = $data['items'] ?? [];
        if (!is_array($rawItems) || empty($rawItems)) {
            throw ValidationException::withMessages([
                'items' => ['Giỏ hàng đang trống. Vui lòng chọn ít nhất một sản phẩm.'],
            ]);
        }

        $rawPaymentMethod = strtolower(trim((string) ($data['payment_method'] ?? 'cod')));
        if (!in_array($rawPaymentMethod, ['cod', 'vietqr', 'bank_transfer'], true)) {
            throw ValidationException::withMessages([
                'payment_method' => ['Phương thức thanh toán không hợp lệ.'],
            ]);
        }

        $storedPaymentMethod = in_array($rawPaymentMethod, ['vietqr', 'bank_transfer'], true)
            ? 'Bank Transfer'
            : 'COD';

        // Idempotent submit: the client key is mapped (keyed HMAC, so it cannot be chosen to forge a
        // payment_ref) onto the sale's unique client_uuid.
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        $clientUuid = $idempotencyKey !== ''
            ? self::clientUuidFromIdempotencyKey($idempotencyKey)
            : (string) Str::uuid();

        if ($idempotencyKey !== '') {
            $existing = $this->findExistingOnlineOrderByClientUuid($clientUuid);
            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return $this->createOnlineOrder(
                $data,
                $rawItems,
                $receiverName,
                $normalizedPhone,
                $province,
                $ward,
                $addressDetail,
                $storedPaymentMethod,
                $clientUuid
            );
        } catch (QueryException $e) {
            if ($idempotencyKey !== '') {
                $existing = $this->findExistingOnlineOrderByClientUuid($clientUuid);
                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    public static function clientUuidFromIdempotencyKey(string $idempotencyKey): string
    {
        $hex = hash_hmac('sha256', 'shop-order:' . $idempotencyKey, (string) config('app.key'));
        // Format as an RFC 4122 v4-shaped UUID (sales.client_uuid is a uuid column).
        $hex[12] = '4';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

    private function findExistingOnlineOrderByClientUuid(string $clientUuid): ?Sale
    {
        $existing = Sale::query()->where('client_uuid', $clientUuid)->first();
        if ($existing === null) {
            return null;
        }

        if ((string) $existing->channel !== Sale::CHANNEL_ONLINE) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Mã chống gửi trùng đơn hàng không hợp lệ.'],
            ]);
        }

        return $existing->load(['saleDetails', 'shippingProvince', 'shippingWard']);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int|string, mixed> $rawItems
     */
    private function createOnlineOrder(
        array $data,
        array $rawItems,
        string $receiverName,
        string $normalizedPhone,
        Province $province,
        Ward $ward,
        string $addressDetail,
        string $storedPaymentMethod,
        string $clientUuid
    ): Sale {
        return DB::transaction(function () use (
            $data,
            $rawItems,
            $receiverName,
            $normalizedPhone,
            $province,
            $ward,
            $addressDetail,
            $storedPaymentMethod,
            $clientUuid
        ): Sale {
            $productIds = collect($rawItems)
                ->pluck('product_id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->unique()
                ->sort()
                ->values()
                ->all();

            if (empty($productIds)) {
                throw ValidationException::withMessages([
                    'items' => ['Danh sách sản phẩm đặt mua không hợp lệ.'],
                ]);
            }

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

            foreach ($products as $product) {
                if (!(bool) ($product->is_online ?? true)) {
                    throw ValidationException::withMessages([
                        'items' => [
                            sprintf('Sản phẩm "%s" hiện không mở bán trên cửa hàng trực tuyến.', $product->product_name),
                        ],
                    ]);
                }
            }

            $unitsByProduct = Schema::hasTable('product_units')
                ? ProductUnit::query()
                    ->whereIn('product_id', $productIds)
                    ->orderBy('ratio')
                    ->orderBy('id')
                    ->get()
                    ->groupBy('product_id')
                : collect();

            $variantsByProduct = Schema::hasTable('product_variants')
                ? ProductVariant::query()
                    ->whereIn('product_id', $productIds)
                    ->orderBy('id')
                    ->get()
                    ->groupBy('product_id')
                : collect();

            $preparedLines = [];
            $totalVnd = 0;

            foreach (array_values($rawItems) as $index => $item) {
                $pid = (int) ($item['product_id'] ?? 0);
                $quantity = (int) ($item['quantity'] ?? 0);

                if ($quantity < 1) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => ['Số lượng sản phẩm phải từ 1 trở lên.'],
                    ]);
                }

                /** @var Product|null $product */
                $product = $products->get($pid);
                if ($product === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => ['Sản phẩm không tồn tại.'],
                    ]);
                }

                $productUnits = $unitsByProduct->get($pid, collect());
                $productVariants = $variantsByProduct->get($pid, collect());
                $activeVariants = $productVariants->where('is_active', true);

                /** @var ProductUnit|null $resolvedUnit */
                $resolvedUnit = null;
                if (!empty($item['product_unit_id'])) {
                    $resolvedUnit = $productUnits->firstWhere('id', (int) $item['product_unit_id']);
                    if ($resolvedUnit === null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.product_unit_id" => ['Đơn vị tính đã chọn không hợp lệ.'],
                        ]);
                    }
                } else {
                    $resolvedUnit = $productUnits->firstWhere('ratio', 1);
                }

                /** @var ProductVariant|null $resolvedVariant */
                $resolvedVariant = null;
                if (!empty($item['variant_id'])) {
                    $resolvedVariant = $activeVariants->firstWhere('id', (int) $item['variant_id']);
                    if ($resolvedVariant === null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_id" => ['Phân loại biến thể đã chọn không hợp lệ hoặc đã ngừng bán.'],
                        ]);
                    }
                } elseif ($activeVariants->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        "items.{$index}.variant_id" => [
                            sprintf('Sản phẩm "%s" có nhiều biến thể, vui lòng chọn phân loại cụ thể.', $product->product_name),
                        ],
                    ]);
                }

                $unitRatio = $resolvedUnit ? max(1, (int) $resolvedUnit->ratio) : 1;
                $unitName = $resolvedUnit
                    ? (string) $resolvedUnit->unit_name
                    : trim((string) ($product->product_unit ?: 'Cái'));
                if ($unitName === '') {
                    $unitName = 'Cái';
                }

                $priceQuote = $this->pricingService->resolveLinePrice(
                    product: $product,
                    quantity: $quantity,
                    customer: null,
                    unit: $resolvedUnit,
                    variant: $resolvedVariant
                );

                $basePriceVnd = (int) $priceQuote['base_price'];
                $unitPriceVnd = (int) $priceQuote['unit_price'];
                $catalogDiscountDiffVnd = max(0, $basePriceVnd - $unitPriceVnd);
                $subTotalVnd = $unitPriceVnd * $quantity;
                $lineUnitCostVnd = $this->costingService->resolveLineCostAtSaleTime(
                    $product,
                    $resolvedVariant,
                    $unitRatio
                );

                $discountType = ((int) $product->product_is_discount === 1 && (int) $product->product_discount_percentage > 0)
                    ? 'percentage'
                    : 'fixed';

                $preparedLines[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->product_name,
                    'product_code' => $resolvedVariant !== null
                        ? (string) $resolvedVariant->sku
                        : (string) ($product->product_code ?? ('SP-' . $product->id)),
                    'product_unit_id' => $resolvedUnit?->id,
                    'unit_name' => $unitName,
                    'unit_ratio' => $unitRatio,
                    'variant_id' => $resolvedVariant?->id,
                    'variant_label' => $resolvedVariant?->variant_label,
                    'quantity' => $quantity,
                    'price' => $basePriceVnd * 100,
                    'unit_price' => $unitPriceVnd * 100,
                    'cost_price' => $lineUnitCostVnd * 100,
                    'sub_total' => $subTotalVnd * 100,
                    'product_discount_amount' => $catalogDiscountDiffVnd * 100,
                    'product_discount_type' => $discountType,
                    'line_discount_type' => null,
                    'line_discount_percentage' => 0,
                    'line_discount_amount' => 0,
                    'product_tax_amount' => 0,
                    'is_gift' => false,
                    'promotion_id' => null,
                    'note' => null,
                ];

                $totalVnd += $subTotalVnd;
            }

            $walkInCustomerId = Customer::query()->whereKey(1)->value('id')
                ?? Customer::query()->orderBy('id')->value('id');

            $paymentRef = make_pos_payment_ref($clientUuid);
            $publicToken = $this->generateUniquePublicToken();
            $note = isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : null;

            $sale = Sale::create([
                'date' => now()->format('Y-m-d H:i:s'),
                'channel' => Sale::CHANNEL_ONLINE,
                'public_order_token' => $publicToken,
                'client_uuid' => $clientUuid,
                'payment_ref' => $paymentRef,
                'customer_id' => $walkInCustomerId,
                'user_id' => null,
                'cash_shift_id' => null,
                'customer_name' => $receiverName,
                'tax_percentage' => 0,
                'tax_amount' => 0,
                'discount_percentage' => 0,
                'discount_amount' => 0,
                'shipping_amount' => 0,
                'total_amount' => $totalVnd * 100,
                'paid_amount' => 0,
                'due_amount' => $totalVnd * 100,
                'change_amount' => 0,
                'points_earned' => 0,
                'points_redeemed' => 0,
                'points_redeemed_amount' => 0,
                'status' => Sale::STATUS_PENDING,
                'payment_status' => 'Unpaid',
                'payment_method' => $storedPaymentMethod,
                'note' => $note,
                'shipping_receiver_name' => $receiverName,
                'shipping_receiver_phone' => $normalizedPhone,
                'shipping_province_code' => $province->code,
                'shipping_ward_code' => $ward->code,
                'shipping_address_detail' => $addressDetail,
                'stock_deducted_at' => null,
            ]);

            foreach ($preparedLines as $line) {
                $line['sale_id'] = $sale->id;
                SaleDetails::create($line);
            }

            return $sale->load(['saleDetails', 'shippingProvince', 'shippingWard']);
        });
    }

    /**
     * Confirm a pending online order: deducts inventory NOW via StockService inside a locked DB transaction.
     */
    public function confirmOrder(Sale $sale, ?User $actor = null): Sale
    {
        $updated = DB::transaction(function () use ($sale, $actor): Sale {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertOnlineOrder($lockedSale);

            if ($lockedSale->status !== Sale::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => [
                        sprintf('Chỉ có thể xác nhận đơn đang ở trạng thái "Chờ xác nhận" (hiện tại: %s).', $lockedSale->status_label_vi),
                    ],
                ]);
            }

            if ($lockedSale->stock_deducted_at === null) {
                $this->deductStockForSale($lockedSale, $actor?->id, 'Xuất kho xác nhận đơn Online ');
                $lockedSale->stock_deducted_at = now();
            }

            $lockedSale->status = Sale::STATUS_CONFIRMED;
            if ($lockedSale->user_id === null && $actor !== null) {
                $lockedSale->user_id = $actor->id;
            }
            $lockedSale->save();

            return $lockedSale->load(['saleDetails', 'shippingProvince', 'shippingWard']);
        });

        DashboardService::clearCache();

        return $updated;
    }

    /**
     * Cancel an online order:
     * - If stock was NOT deducted yet (`stock_deducted_at === null`), transitions to `Cancelled` without touching stock.
     * - If stock WAS already deducted (`stock_deducted_at !== null`), restores stock via StockService and clears `stock_deducted_at`.
     */
    public function cancelOrder(Sale $sale, ?string $reason = null, ?User $actor = null): Sale
    {
        $updated = DB::transaction(function () use ($sale, $reason, $actor): Sale {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertOnlineOrder($lockedSale);

            if ($lockedSale->status === Sale::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => ['Đơn đặt hàng này đã được hủy trước đó.'],
                ]);
            }

            if ($lockedSale->status === Sale::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'status' => ['Đơn đặt hàng đã hoàn thành không thể hủy trực tiếp; vui lòng lập phiếu trả hàng bán.'],
                ]);
            }

            // Money already received (e.g. a bank transfer auto-confirmed by webhook) must never be erased by a
            // cancellation: deleting the SalePayment would void its cashbook receipt although the customer paid.
            $paidCents = (int) SalePayment::query()
                ->where('sale_id', $lockedSale->id)
                ->lockForUpdate()
                ->sum('amount');

            if ($paidCents > 0) {
                throw ValidationException::withMessages([
                    'status' => [
                        sprintf(
                            'Đơn đặt hàng %s đã ghi nhận thanh toán %s nên không thể hủy trực tiếp. Vui lòng hoàn thành đơn rồi lập phiếu trả hàng bán để hoàn tiền cho khách.',
                            $lockedSale->reference,
                            format_currency((int) round($paidCents / 100))
                        ),
                    ],
                ]);
            }

            if ($lockedSale->stock_deducted_at !== null) {
                $this->restoreStockForSale($lockedSale, $actor?->id, $reason);
                $lockedSale->stock_deducted_at = null;
            }

            $this->cashbookService->voidByReference(
                $lockedSale,
                'Hủy đơn đặt hàng Online ' . $lockedSale->reference
            );

            $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
            $updatedNote = $lockedSale->note;
            if ($cleanReason !== null) {
                $reasonLine = 'Lý do hủy: ' . $cleanReason;
                $updatedNote = $updatedNote ? ($updatedNote . ' | ' . $reasonLine) : $reasonLine;
            }

            $lockedSale->status = Sale::STATUS_CANCELLED;
            $lockedSale->paid_amount = 0;
            $lockedSale->due_amount = 0;
            $lockedSale->payment_status = 'Unpaid';
            $lockedSale->note = $updatedNote;
            if ($lockedSale->user_id === null && $actor !== null) {
                $lockedSale->user_id = $actor->id;
            }
            $lockedSale->save();

            return $lockedSale->load(['saleDetails', 'shippingProvince', 'shippingWard']);
        });

        DashboardService::clearCache();

        return $updated;
    }

    /**
     * Complete an online order:
     * - Deducts stock first if the order skipped the Confirm step (`stock_deducted_at === null`).
     * - Records remaining payment via SalePayment (which automatically syncs 1 PT- receipt voucher to CashbookService)
     *   when `collect_payment` is true (default).
     * - Marks `status = 'Completed'`.
     *
     * @param array<string, mixed> $options
     */
    public function completeOrder(Sale $sale, array $options = [], ?User $actor = null): Sale
    {
        $collectPayment = array_key_exists('collect_payment', $options)
            ? (bool) $options['collect_payment']
            : true;

        $updated = DB::transaction(function () use ($sale, $options, $collectPayment, $actor): Sale {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertOnlineOrder($lockedSale);

            if ($lockedSale->status === Sale::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => ['Không thể hoàn thành đơn đặt hàng đã bị hủy.'],
                ]);
            }

            if ($lockedSale->status === Sale::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'status' => ['Đơn đặt hàng này đã được hoàn thành trước đó.'],
                ]);
            }

            if ($lockedSale->stock_deducted_at === null) {
                $this->deductStockForSale($lockedSale, $actor?->id, 'Xuất kho hoàn thành đơn Online ');
                $lockedSale->stock_deducted_at = now();
            }

            $totalCents = (int) $lockedSale->getRawOriginal('total_amount');
            $existingPaidCents = (int) SalePayment::query()
                ->where('sale_id', $lockedSale->id)
                ->lockForUpdate()
                ->sum('amount');

            $remainingDueCents = max(0, $totalCents - $existingPaidCents);
            $remainingDueVnd = (int) round($remainingDueCents / 100);

            if ($collectPayment && $remainingDueVnd > 0) {
                $requestedMethod = strtolower(trim((string) ($options['payment_method'] ?? '')));
                $resolvedMethod = match ($requestedMethod) {
                    'bank_transfer', 'bank transfer', 'vietqr' => 'Bank Transfer',
                    'cash', 'cod' => 'Cash',
                    default => strtolower((string) $lockedSale->payment_method) === 'bank transfer'
                        ? 'Bank Transfer'
                        : 'Cash',
                };

                SalePayment::create([
                    'date' => now()->format('Y-m-d H:i:s'),
                    'reference' => 'INV/' . $lockedSale->reference,
                    'amount' => $remainingDueVnd,
                    'sale_id' => $lockedSale->id,
                    'payment_method' => $resolvedMethod,
                    'note' => 'Thu tiền hoàn thành đơn đặt hàng Online ' . $lockedSale->reference,
                ]);

                $existingPaidCents += ($remainingDueVnd * 100);
            }

            $newDueCents = max(0, $totalCents - $existingPaidCents);
            $paymentStatus = $newDueCents === 0
                ? 'Paid'
                : ($existingPaidCents > 0 ? 'Partial' : 'Unpaid');

            // Revenue is recognised when the order is completed, not when it was placed on /shop:
            // move the sale date to the completion time (the placement time stays in created_at).
            $lockedSale->date = now()->format('Y-m-d H:i:s');
            $lockedSale->status = Sale::STATUS_COMPLETED;
            $lockedSale->paid_amount = min($totalCents, $existingPaidCents);
            $lockedSale->due_amount = $newDueCents;
            $lockedSale->payment_status = $paymentStatus;
            if ($lockedSale->user_id === null && $actor !== null) {
                $lockedSale->user_id = $actor->id;
            }
            $lockedSale->save();

            return $lockedSale->load(['saleDetails', 'salePayments', 'shippingProvince', 'shippingWard']);
        });

        DashboardService::clearCache();

        return $updated;
    }

    private function assertOnlineOrder(Sale $sale): void
    {
        if ((string) ($sale->channel ?? '') !== Sale::CHANNEL_ONLINE) {
            throw ValidationException::withMessages([
                'sale' => ['Đơn hàng này không phải là đơn đặt hàng trực tuyến.'],
            ]);
        }
    }

    private function deductStockForSale(Sale $lockedSale, ?int $userId, string $notePrefix): void
    {
        $details = SaleDetails::without(['product'])
            ->where('sale_id', $lockedSale->id)
            ->orderBy('id')
            ->get();

        foreach ($details as $detail) {
            if (!$detail->product_id) {
                continue;
            }

            $unitRatio = max(1, (int) ($detail->unit_ratio ?? 1));
            $baseQty = max(1, (int) $detail->quantity) * $unitRatio;
            $variantId = !empty($detail->variant_id) ? (int) $detail->variant_id : null;
            $variantSuffix = !empty($detail->variant_label) ? ' [' . $detail->variant_label . ']' : '';
            $unitName = trim((string) ($detail->unit_name ?: 'Cái'));
            $unitSuffix = $unitRatio > 1
                ? sprintf(' (%d %s x%d)', (int) $detail->quantity, $unitName, $unitRatio)
                : sprintf(' (%d %s)', (int) $detail->quantity, $unitName);

            $rawCostCents = (int) $detail->getRawOriginal('cost_price');
            $baseUnitCostVnd = $rawCostCents > 0
                ? (int) round(($rawCostCents / 100) / $unitRatio)
                : null;

            $this->stockService->move(
                product: (int) $detail->product_id,
                quantityDelta: -$baseQty,
                type: StockMovement::TYPE_SALE,
                reference: $lockedSale,
                note: $notePrefix . $lockedSale->reference . $variantSuffix . $unitSuffix,
                unitCostVnd: $baseUnitCostVnd,
                userId: $userId,
                enforceStockCheck: true,
                variantId: $variantId
            );
        }
    }

    private function restoreStockForSale(Sale $lockedSale, ?int $userId, ?string $reason = null): void
    {
        $details = SaleDetails::without(['product'])
            ->where('sale_id', $lockedSale->id)
            ->orderBy('id')
            ->get();

        $reasonSuffix = ($reason !== null && trim($reason) !== '') ? ' — ' . trim($reason) : '';

        foreach ($details as $detail) {
            if (!$detail->product_id) {
                continue;
            }

            $unitRatio = max(1, (int) ($detail->unit_ratio ?? 1));
            $baseQty = max(1, (int) $detail->quantity) * $unitRatio;
            $variantId = !empty($detail->variant_id) ? (int) $detail->variant_id : null;
            $variantSuffix = !empty($detail->variant_label) ? ' [' . $detail->variant_label . ']' : '';

            $rawCostCents = (int) $detail->getRawOriginal('cost_price');
            $baseUnitCostVnd = $rawCostCents > 0
                ? (int) round(($rawCostCents / 100) / $unitRatio)
                : null;

            $this->stockService->move(
                product: (int) $detail->product_id,
                quantityDelta: $baseQty,
                type: StockMovement::TYPE_SALE_RETURN,
                reference: $lockedSale,
                note: 'Hoàn kho do hủy đơn Online ' . $lockedSale->reference . $variantSuffix . $reasonSuffix,
                unitCostVnd: $baseUnitCostVnd,
                userId: $userId,
                enforceStockCheck: false,
                variantId: $variantId
            );
        }
    }

    private function generateUniquePublicToken(): string
    {
        do {
            $token = Str::random(40);
            $exists = Sale::query()->where('public_order_token', $token)->exists();
        } while ($exists);

        return $token;
    }
}
