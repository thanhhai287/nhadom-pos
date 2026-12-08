<?php

namespace Modules\SalesReturn\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\StockService;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Services\CashShiftService;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class SaleReturnService
{
    public const ALLOWED_REFUND_METHODS = ['Cash', 'Bank Transfer', 'Debt Credit'];

    /**
     * Build returnable line breakdown for an original Sale (for UI preview and validation).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildReturnableLines(Sale $sale, bool $lockPreviousReturns = false): array
    {
        $detailsQuery = $sale->saleDetails()->orderBy('id');
        if ($lockPreviousReturns) {
            // Lock the original lines too, so the returnable caps cannot change underneath this return.
            $detailsQuery->lockForUpdate();
        }
        $details = $detailsQuery->get();
        if ($details->isEmpty()) {
            return [];
        }

        $prevQuery = DB::table('sale_return_details')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_details.sale_return_id')
            ->where('sale_returns.sale_id', $sale->id)
            ->where('sale_returns.status', 'Completed')
            ->whereNotNull('sale_return_details.sale_detail_id');

        if ($lockPreviousReturns) {
            $prevQuery->lockForUpdate();
        }

        $prevRows = $prevQuery
            ->select(
                'sale_return_details.sale_detail_id',
                'sale_return_details.quantity',
                'sale_return_details.sub_total'
            )
            ->get();

        $returnedQtyByDetail = [];
        $refundedVndByDetail = [];
        foreach ($prevRows as $row) {
            $did = (int) $row->sale_detail_id;
            $returnedQtyByDetail[$did] = ($returnedQtyByDetail[$did] ?? 0) + (int) $row->quantity;
            $refundedVndByDetail[$did] = ($refundedVndByDetail[$did] ?? 0) + (int) round(((int) $row->sub_total) / 100);
        }

        $lineNetPayables = $this->allocateOrderDiscountAcrossDetails($sale, $details);

        $result = [];
        foreach ($details as $detail) {
            $did = (int) $detail->id;
            $purchasedQty = (int) $detail->quantity;
            $returnedQty = (int) ($returnedQtyByDetail[$did] ?? 0);
            $remainingQty = max(0, $purchasedQty - $returnedQty);
            $lineNetTotalVnd = $lineNetPayables[$did]['net_payable_vnd'];
            $allocatedOrderDiscountVnd = $lineNetPayables[$did]['allocated_order_discount_vnd'];
            $alreadyRefundedVnd = (int) ($refundedVndByDetail[$did] ?? 0);

            $effectiveRefundPerUnitVnd = $purchasedQty > 0
                ? (int) round($lineNetTotalVnd / $purchasedQty)
                : 0;

            $result[$did] = [
                'detail' => $detail,
                'sale_detail_id' => $did,
                'product_id' => $detail->product_id,
                'product_name' => $detail->product_name,
                'product_code' => $detail->product_code,
                'unit_name' => $detail->unit_name,
                'unit_ratio' => max(1, (int) ($detail->unit_ratio ?? 1)),
                'variant_id' => $detail->variant_id,
                'variant_label' => $detail->variant_label,
                'purchased_quantity' => $purchasedQty,
                'returned_quantity' => $returnedQty,
                'remaining_quantity' => $remainingQty,
                'line_sub_total_vnd' => (int) round($detail->sub_total),
                'allocated_order_discount_vnd' => $allocatedOrderDiscountVnd,
                'line_net_payable_vnd' => $lineNetTotalVnd,
                'already_refunded_vnd' => $alreadyRefundedVnd,
                'unit_refund_preview_vnd' => $effectiveRefundPerUnitVnd,
            ];
        }

        return $result;
    }

    /**
     * Execute an invoice-linked sales return safely inside a DB transaction with row locks.
     */
    public function createFromSale(Sale $saleInput, array $data, User $user): SaleReturn
    {
        return DB::transaction(function () use ($saleInput, $data, $user) {
            /** @var Sale $sale */
            $sale = Sale::query()->whereKey($saleInput->id)->lockForUpdate()->firstOrFail();

            if ($sale->status !== 'Completed') {
                throw ValidationException::withMessages([
                    'sale_id' => ['Chỉ có thể trả hàng từ hóa đơn đã hoàn tất.'],
                ]);
            }

            $refundMethod = (string) ($data['refund_method'] ?? 'Cash');
            if (!in_array($refundMethod, self::ALLOWED_REFUND_METHODS, true)) {
                throw ValidationException::withMessages([
                    'refund_method' => ['Phương thức hoàn tiền không hợp lệ.'],
                ]);
            }

            $reason = isset($data['reason']) ? trim((string) $data['reason']) : '';
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'reason' => ['Vui lòng nhập lý do trả hàng.'],
                ]);
            }

            $returnableMap = $this->buildReturnableLines($sale, true);
            $previousRefundsVnd = array_sum(array_map(
                static fn (array $meta): int => (int) ($meta['already_refunded_vnd'] ?? 0),
                $returnableMap
            ));

            $requestedByDetailId = [];
            foreach (($data['items'] ?? []) as $item) {
                $detailId = (int) ($item['sale_detail_id'] ?? 0);
                $qty = (int) ($item['quantity'] ?? 0);
                if ($qty < 0) {
                    throw ValidationException::withMessages([
                        'items' => ['Số lượng trả hàng không được nhỏ hơn 0.'],
                    ]);
                }
                if ($qty === 0) {
                    continue;
                }
                $requestedByDetailId[$detailId] = ($requestedByDetailId[$detailId] ?? 0) + $qty;
            }

            if (empty($requestedByDetailId)) {
                throw ValidationException::withMessages([
                    'items' => ['Vui lòng chọn ít nhất 1 sản phẩm có số lượng trả lớn hơn 0.'],
                ]);
            }

            $preparedReturnDetails = [];
            $restoreBuckets = [];
            $totalRefundVnd = 0;
            $totalAllocatedOrderDiscountForReturnVnd = 0;

            foreach ($requestedByDetailId as $detailId => $returnQty) {
                if (!isset($returnableMap[$detailId])) {
                    throw ValidationException::withMessages([
                        'items' => ['Một hoặc nhiều dòng sản phẩm không thuộc hóa đơn gốc.'],
                    ]);
                }

                $meta = $returnableMap[$detailId];
                /** @var SaleDetails $origDetail */
                $origDetail = $meta['detail'];
                $remainingQty = (int) $meta['remaining_quantity'];

                if ($returnQty > $remainingQty) {
                    throw ValidationException::withMessages([
                        'items' => [
                            sprintf(
                                'Số lượng trả của "%s" (%d) vượt quá số lượng còn được trả (%d).',
                                $origDetail->product_name,
                                $returnQty,
                                $remainingQty
                            ),
                        ],
                    ]);
                }

                $purchasedQty = (int) $meta['purchased_quantity'];
                $alreadyReturnedQty = (int) $meta['returned_quantity'];
                $newCumulativeQty = $alreadyReturnedQty + $returnQty;

                // Cumulative proportional rounding ensures multi-part returns sum to exact line_net_payable_vnd
                $cumulativeTargetRefundVnd = $purchasedQty > 0
                    ? (int) round($meta['line_net_payable_vnd'] * $newCumulativeQty / $purchasedQty)
                    : 0;
                $lineRefundVnd = max(0, $cumulativeTargetRefundVnd - (int) $meta['already_refunded_vnd']);

                $allocatedOrderDiscountForThisReturnVnd = $purchasedQty > 0
                    ? (int) round($meta['allocated_order_discount_vnd'] * $returnQty / $purchasedQty)
                    : 0;

                $effectiveReturnUnitVnd = $returnQty > 0
                    ? (int) round($lineRefundVnd / $returnQty)
                    : 0;

                $unitRatio = max(1, (int) ($origDetail->unit_ratio ?? 1));
                $origVariantId = $origDetail->variant_id ? (int) $origDetail->variant_id : null;

                $preparedReturnDetails[] = [
                    'sale_detail_id' => $origDetail->id,
                    'product_id' => $origDetail->product_id,
                    'product_name' => $origDetail->product_name,
                    'product_code' => (string) ($origDetail->product_code ?? ''),
                    'product_unit_id' => $origDetail->product_unit_id,
                    'unit_name' => $origDetail->unit_name,
                    'unit_ratio' => $unitRatio,
                    'variant_id' => $origVariantId,
                    'variant_label' => $origDetail->variant_label,
                    'quantity' => $returnQty,
                    'price' => (int) round($origDetail->unit_price) * 100,
                    'unit_price' => $effectiveReturnUnitVnd * 100,
                    'sub_total' => $lineRefundVnd * 100,
                    'product_discount_amount' => $allocatedOrderDiscountForThisReturnVnd * 100,
                    'product_discount_type' => 'fixed',
                    'product_tax_amount' => 0,
                ];

                $totalRefundVnd += $lineRefundVnd;
                $totalAllocatedOrderDiscountForReturnVnd += $allocatedOrderDiscountForThisReturnVnd;

                if ($origDetail->product_id !== null) {
                    $pid = (int) $origDetail->product_id;
                    $bucketKey = $pid . ':' . ($origVariantId ?? 0);
                    if (!isset($restoreBuckets[$bucketKey])) {
                        $restoreBuckets[$bucketKey] = [
                            'product_id' => $pid,
                            'variant_id' => $origVariantId,
                            'variant_label' => $origDetail->variant_label,
                            'quantity' => 0,
                        ];
                    }
                    $restoreBuckets[$bucketKey]['quantity'] += ($returnQty * $unitRatio);
                }
            }

            $settlement = $this->planRefundSettlement($sale, $totalRefundVnd, $previousRefundsVnd);

            if ($refundMethod === 'Debt Credit') {
                $currentSaleDueVnd = (int) round($sale->due_amount);
                if ($currentSaleDueVnd <= 0) {
                    throw ValidationException::withMessages([
                        'refund_method' => ['Hóa đơn gốc không có công nợ để cấn trừ. Vui lòng chọn hoàn tiền mặt hoặc chuyển khoản.'],
                    ]);
                }

                if ($settlement['cash_refund_vnd'] > 0) {
                    throw ValidationException::withMessages([
                        'refund_method' => [
                            sprintf(
                                'Số tiền hoàn trả (%s ₫) vượt quá số nợ còn lại trên hóa đơn (%s ₫).',
                                number_format($totalRefundVnd, 0, ',', '.'),
                                number_format($currentSaleDueVnd, 0, ',', '.')
                            ),
                        ],
                    ]);
                }
            }

            if ($settlement['due_reduction_vnd'] > 0) {
                $newSaleDueVnd = max(0, (int) round($sale->due_amount) - $settlement['due_reduction_vnd']);
                $netSalePaidVnd = max(0, (int) round($sale->paid_amount) - (int) round($sale->change_amount ?? 0));
                $nextPaymentStatus = $newSaleDueVnd === 0
                    ? 'Paid'
                    : ($netSalePaidVnd > 0 ? 'Partial' : 'Unpaid');

                $sale->update([
                    'due_amount' => $newSaleDueVnd * 100,
                    'payment_status' => $nextPaymentStatus,
                ]);
            }

            $cashRefundVnd = $settlement['cash_refund_vnd'];
            $settledVnd = $settlement['due_reduction_vnd'] + $settlement['points_restored_vnd'] + $cashRefundVnd;

            $cashShiftId = null;
            if ($refundMethod === 'Cash' && $cashRefundVnd > 0) {
                $openShift = app(CashShiftService::class)->getOpenShiftForUser($user);
                $cashShiftId = $openShift?->id;
            }

            $nowFormatted = now()->format('Y-m-d H:i:s');

            $saleReturn = SaleReturn::create([
                'date' => $nowFormatted,
                'sale_id' => $sale->id,
                'customer_id' => $sale->customer_id,
                'user_id' => $user->id,
                'cash_shift_id' => $cashShiftId,
                'customer_name' => $sale->customer_name,
                'tax_percentage' => 0,
                'tax_amount' => 0,
                'discount_percentage' => 0,
                'discount_amount' => $totalAllocatedOrderDiscountForReturnVnd * 100,
                'shipping_amount' => 0,
                'total_amount' => $totalRefundVnd * 100,
                'paid_amount' => $settledVnd * 100,
                'due_amount' => 0,
                'due_reduction_amount' => $settlement['due_reduction_vnd'] * 100,
                'points_restored' => $settlement['points_restored'],
                'points_restored_amount' => $settlement['points_restored_vnd'] * 100,
                'status' => 'Completed',
                'payment_status' => 'Paid',
                'payment_method' => $refundMethod,
                'refund_method' => $refundMethod,
                'note' => $reason,
                'reason' => $reason,
            ]);

            foreach ($preparedReturnDetails as $detailRow) {
                $detailRow['sale_return_id'] = $saleReturn->id;
                SaleReturnDetail::create($detailRow);
            }

            if (!empty($restoreBuckets)) {
                ksort($restoreBuckets, SORT_NATURAL);

                $stockService = app(StockService::class);
                foreach ($restoreBuckets as $bucket) {
                    $pid = (int) $bucket['product_id'];
                    if (!Product::without(['media'])->whereKey($pid)->exists()) {
                        continue;
                    }

                    $vid = $bucket['variant_id'];
                    if ($vid !== null && !ProductVariant::query()->where('product_id', $pid)->whereKey($vid)->exists()) {
                        $vid = null;
                    }

                    $varNote = !empty($bucket['variant_label']) ? ' [' . $bucket['variant_label'] . ']' : '';
                    $stockService->move(
                        product: $pid,
                        quantityDelta: (int) $bucket['quantity'],
                        type: StockMovement::TYPE_SALE_RETURN,
                        reference: $saleReturn,
                        note: sprintf('Khách trả hàng theo hóa đơn %s%s (%s)', $sale->reference, $varNote, $reason),
                        userId: $user->id,
                        variantId: $vid
                    );
                }
            }

            // Record cash/bank outflow in sale_return_payments (note: SaleReturnPayment has setAmountAttribute * 100)
            // Capped at what the customer actually paid in cash/bank for the original sale (minus earlier refunds).
            if ($cashRefundVnd > 0 && in_array($refundMethod, ['Cash', 'Bank Transfer'], true)) {
                SaleReturnPayment::create([
                    'date' => $nowFormatted,
                    'reference' => 'RET/' . $saleReturn->reference,
                    'amount' => $cashRefundVnd,
                    'sale_return_id' => $saleReturn->id,
                    'payment_method' => $refundMethod,
                    'note' => 'Hoàn tiền trả hàng theo đơn ' . $sale->reference,
                ]);
            }

            $loyaltyService = app(\Modules\People\Services\LoyaltyService::class);

            if ($settlement['points_restored'] > 0) {
                $loyaltyService->restoreRedeemedForSaleReturn(
                    sale: $sale,
                    saleReturn: $saleReturn,
                    points: $settlement['points_restored'],
                    user: $user
                );
            }

            $loyaltyService->deductForSaleReturn(
                sale: $sale,
                saleReturn: $saleReturn,
                returnRefundVnd: $totalRefundVnd,
                previousRefundsVnd: $previousRefundsVnd,
                user: $user
            );

            return $saleReturn->fresh(['saleReturnDetails', 'saleReturnPayments', 'sale']);
        });
    }

    /**
     * Decide how the value of returned goods is settled with the customer, in this order:
     * 1. reduce the original sale's remaining debt (credit sales),
     * 2. give back loyalty points the sale redeemed, proportionally to the cumulative returned value,
     * 3. refund cash/bank, capped at what the customer actually paid with cash/bank minus earlier refunds.
     * Whatever is left after the cap was never paid by the customer and is not refunded.
     * Must be called with the sale row locked (FOR UPDATE).
     *
     * @return array{due_reduction_vnd: int, points_restored: int, points_restored_vnd: int, cash_refund_vnd: int}
     */
    private function planRefundSettlement(Sale $sale, int $returnValueVnd, int $previousReturnValueVnd): array
    {
        $returnValueVnd = max(0, $returnValueVnd);

        $saleDueVnd = max(0, (int) round($sale->due_amount));
        $dueReductionVnd = min($saleDueVnd, $returnValueVnd);
        $remainingVnd = $returnValueVnd - $dueReductionVnd;

        $previousReturns = DB::table('sale_returns')
            ->where('sale_id', $sale->id)
            ->where('status', 'Completed')
            ->selectRaw('COALESCE(SUM(points_restored), 0) as pts, COALESCE(SUM(points_restored_amount), 0) as pts_cents')
            ->first();
        $previousPointsRestored = (int) ($previousReturns->pts ?? 0);
        $previousPointsRestoredVnd = (int) round(((int) ($previousReturns->pts_cents ?? 0)) / 100);

        $pointsRedeemed = max(0, (int) ($sale->points_redeemed ?? 0));
        $pointsRedeemedVnd = max(0, (int) round((float) ($sale->points_redeemed_amount ?? 0)));
        $pointsRestored = 0;
        $pointsRestoredVnd = 0;

        if ($remainingVnd > 0 && $pointsRedeemed > 0 && $pointsRedeemedVnd > 0) {
            $pointUnitVnd = max(1, intdiv($pointsRedeemedVnd, $pointsRedeemed));
            $saleTotalVnd = max(0, (int) round($sale->total_amount));
            $cumulativeReturnedVnd = max(0, $previousReturnValueVnd) + $returnValueVnd;

            $targetCumulativePoints = ($saleTotalVnd <= 0 || $cumulativeReturnedVnd >= $saleTotalVnd)
                ? $pointsRedeemed
                : intdiv($pointsRedeemed * $cumulativeReturnedVnd, $saleTotalVnd);

            $pointsRestored = max(0, min(
                $pointsRedeemed - $previousPointsRestored,
                $targetCumulativePoints - $previousPointsRestored,
                intdiv($remainingVnd, $pointUnitVnd)
            ));
            $pointsRestoredVnd = $pointsRestored * $pointUnitVnd;
            $remainingVnd -= $pointsRestoredVnd;
        }

        $previousCashRefundCents = (int) DB::table('sale_return_payments')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_payments.sale_return_id')
            ->where('sale_returns.sale_id', $sale->id)
            ->where('sale_returns.status', 'Completed')
            ->sum('sale_return_payments.amount');
        $previousCashRefundVnd = (int) round($previousCashRefundCents / 100);

        $netPaidVnd = max(0, (int) round($sale->paid_amount) - (int) round($sale->change_amount ?? 0));
        $cashPaidVnd = max(0, $netPaidVnd - $pointsRedeemedVnd);
        $cashRefundableVnd = max(0, $cashPaidVnd - $previousCashRefundVnd);
        $cashRefundVnd = min($remainingVnd, $cashRefundableVnd);

        return [
            'due_reduction_vnd' => $dueReductionVnd,
            'points_restored' => $pointsRestored,
            'points_restored_vnd' => $pointsRestoredVnd,
            'cash_refund_vnd' => $cashRefundVnd,
        ];
    }

    /**
     * Allocate sale.discount_amount across lines proportionally so SUM(net_payable_vnd) === sale.total_amount.
     *
     * @param Collection<int, SaleDetails> $details
     * @return array<int, array{allocated_order_discount_vnd: int, net_payable_vnd: int}>
     */
    private function allocateOrderDiscountAcrossDetails(Sale $sale, Collection $details): array
    {
        $itemsSubtotalVnd = 0;
        $lastPositiveDetailId = null;

        foreach ($details as $detail) {
            $lineSubVnd = max(0, (int) round($detail->sub_total));
            $itemsSubtotalVnd += $lineSubVnd;
            if ($lineSubVnd > 0) {
                $lastPositiveDetailId = (int) $detail->id;
            }
        }

        $saleTotalVnd = max(0, (int) round($sale->total_amount));
        $effectiveOrderDiscountVnd = max(0, $itemsSubtotalVnd - $saleTotalVnd);

        $allocatedMap = [];
        $allocatedSumSoFar = 0;

        foreach ($details as $detail) {
            $did = (int) $detail->id;
            $lineSubVnd = max(0, (int) round($detail->sub_total));

            if ($itemsSubtotalVnd <= 0 || $lineSubVnd <= 0 || $effectiveOrderDiscountVnd <= 0) {
                $allocatedMap[$did] = [
                    'allocated_order_discount_vnd' => 0,
                    'net_payable_vnd' => $lineSubVnd,
                ];
                continue;
            }

            if ($did === $lastPositiveDetailId) {
                $allocatedDisc = max(0, $effectiveOrderDiscountVnd - $allocatedSumSoFar);
            } else {
                $allocatedDisc = (int) round($effectiveOrderDiscountVnd * $lineSubVnd / $itemsSubtotalVnd);
                $allocatedDisc = min($lineSubVnd, max(0, $allocatedDisc));
                $allocatedSumSoFar += $allocatedDisc;
            }

            $allocatedMap[$did] = [
                'allocated_order_discount_vnd' => $allocatedDisc,
                'net_payable_vnd' => max(0, $lineSubVnd - $allocatedDisc),
            ];
        }

        return $allocatedMap;
    }
}
