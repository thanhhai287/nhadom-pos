<?php

namespace Modules\Adjustment\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Adjustment\Entities\StockWriteOff;
use Modules\Adjustment\Entities\StockWriteOffItem;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\StockService;

class StockWriteOffService
{
    public function __construct(
        private readonly StockService $stockService
    ) {
    }

    /**
     * Record a stock write-off voucher inside a database transaction and immediately deduct inventory via StockService.
     */
    public function createWriteOff(array $data, ?int $userId = null): StockWriteOff
    {
        $items = array_values((array) ($data['items'] ?? []));
        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => ['Vui lòng chọn ít nhất một sản phẩm để xuất hủy.'],
            ]);
        }

        $reasonCategory = (string) ($data['reason_category'] ?? StockWriteOff::REASON_DAMAGED);
        if (!array_key_exists($reasonCategory, StockWriteOff::REASON_LABELS)) {
            $reasonCategory = StockWriteOff::REASON_OTHER;
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            $reason = StockWriteOff::REASON_LABELS[$reasonCategory];
        }

        $note = isset($data['note']) && trim((string) $data['note']) !== ''
            ? trim((string) $data['note'])
            : null;

        $writeOffDate = !empty($data['write_off_date'])
            ? $data['write_off_date']
            : now();

        return DB::transaction(function () use ($items, $reasonCategory, $reason, $note, $writeOffDate, $userId): StockWriteOff {
            $writeOff = StockWriteOff::create([
                'reference' => $this->generateUniqueReference(),
                'write_off_date' => $writeOffDate,
                'reason_category' => $reasonCategory,
                'reason' => $reason,
                'total_quantity' => 0,
                'total_amount' => 0,
                'note' => $note,
                'user_id' => $userId,
            ]);

            $totalQty = 0;
            $totalAmountRaw = 0;

            foreach ($items as $index => $line) {
                $productId = (int) ($line['product_id'] ?? 0);
                $quantity = (int) ($line['quantity'] ?? 0);
                $variantId = !empty($line['variant_id']) ? (int) $line['variant_id'] : null;
                $itemReason = isset($line['item_reason']) && trim((string) $line['item_reason']) !== ''
                    ? trim((string) $line['item_reason'])
                    : null;

                if ($quantity <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => ['Số lượng xuất hủy phải lớn hơn 0.'],
                    ]);
                }

                /** @var Product|null $lockedProduct */
                $lockedProduct = Product::without(['media'])
                    ->whereKey($productId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedProduct === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => ['Sản phẩm xuất hủy không tồn tại.'],
                    ]);
                }

                $activeVariants = ProductVariant::query()
                    ->where('product_id', $lockedProduct->id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get();

                $lockedVariant = null;
                if ($variantId !== null) {
                    $lockedVariant = $activeVariants->firstWhere('id', $variantId)
                        ?? ProductVariant::query()
                            ->where('product_id', $lockedProduct->id)
                            ->whereKey($variantId)
                            ->lockForUpdate()
                            ->first();

                    if ($lockedVariant === null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_id" => ['Biến thể sản phẩm đã chọn không hợp lệ.'],
                        ]);
                    }
                } elseif ($activeVariants->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        "items.{$index}.variant_id" => [
                            sprintf('Sản phẩm "%s" có nhiều biến thể, vui lòng chọn biến thể cụ thể.', $lockedProduct->product_name),
                        ],
                    ]);
                }

                $unitCostVnd = $lockedVariant !== null && ((float) $lockedVariant->cost) > 0
                    ? max(0, (int) round($lockedVariant->cost))
                    : max(0, (int) round($lockedProduct->product_cost));

                $unitCostRaw = $unitCostVnd * 100;
                $subTotalRaw = $quantity * $unitCostRaw;

                StockWriteOffItem::create([
                    'stock_write_off_id' => $writeOff->id,
                    'product_id' => $lockedProduct->id,
                    'variant_id' => $lockedVariant?->id,
                    'variant_label' => $lockedVariant?->variant_label,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCostRaw,
                    'sub_total' => $subTotalRaw,
                    'item_reason' => $itemReason,
                ]);

                $variantPart = $lockedVariant ? ' [' . $lockedVariant->variant_label . ']' : '';
                $reasonPart = $itemReason ?: $reason;

                $this->stockService->move(
                    product: $lockedProduct,
                    quantityDelta: -$quantity,
                    type: StockMovement::TYPE_WRITE_OFF,
                    reference: $writeOff,
                    note: sprintf('Xuất hủy %s%s — %s', $writeOff->reference, $variantPart, $reasonPart),
                    unitCostVnd: $unitCostVnd,
                    userId: $userId,
                    enforceStockCheck: true,
                    variantId: $lockedVariant?->id
                );

                $totalQty += $quantity;
                $totalAmountRaw += $subTotalRaw;
            }

            $writeOff->update([
                'total_quantity' => $totalQty,
                'total_amount' => $totalAmountRaw,
            ]);

            $this->recordCashbookHook($writeOff);

            return $writeOff->fresh(['items.product', 'items.variant', 'user']);
        });
    }

    /**
     * Hook reserved for T22 (Cashbook / Sổ quỹ) integration.
     */
    protected function recordCashbookHook(StockWriteOff $writeOff): void
    {
        // TODO(T22): Khi module Cashbook (Sổ quỹ) hoàn tất ở Giai đoạn 3, kết nối tại đây
        // để hạch toán chi phí hủy hàng (affects_pnl = true) nếu nghiệp vụ sổ quỹ yêu cầu.
    }

    private function generateUniqueReference(): string
    {
        $next = ((int) StockWriteOff::query()->max('id')) + 1;
        do {
            $candidate = make_reference_id('XH', $next);
            $exists = StockWriteOff::query()->where('reference', $candidate)->exists();
            $next++;
        } while ($exists);

        return $candidate;
    }
}
