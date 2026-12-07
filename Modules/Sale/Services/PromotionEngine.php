<?php

namespace Modules\Sale\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Pure PHP Promotion & Voucher evaluation engine (zero database/Eloquent dependencies).
 * All monetary amounts in inputs and outputs are whole VND integers.
 */
class PromotionEngine
{
    public const TYPE_ORDER_DISCOUNT = 'order_discount';
    public const TYPE_PRODUCT_DISCOUNT = 'product_discount';
    public const TYPE_BUY_X_GET_Y = 'buy_x_get_y';

    /**
     * Evaluate cart against promotion definitions and select the plan maximizing customer benefit
     * (monetary discount + market value of free gifts).
     *
     * @param array<int, array<string, mixed>> $cartLines
     * @param array<string, mixed> $customerContext
     * @param array<int, array<string, mixed>> $promotionDefinitions
     * @param array<int, int>|null $selectedPromotionIds null = auto_apply promotions; array = explicit selection
     * @param array<int, int> $giftMarketPrices Map of [product_id => market_unit_price_vnd]
     * @return array{
     *     cart_subtotal: int,
     *     eligible_promotions: array<int, array<string, mixed>>,
     *     applied_promotions: array<int, array<string, mixed>>,
     *     total_discount_amount: int,
     *     total_gift_value: int,
     *     total_benefit_value: int,
     *     gift_items: array<int, array<string, mixed>>,
     *     ineligible_reasons: array<int, string>
     * }
     */
    public function evaluate(
        array $cartLines,
        array $customerContext,
        CarbonImmutable $evaluatedAt,
        array $promotionDefinitions,
        ?array $selectedPromotionIds = null,
        array $giftMarketPrices = [],
        ?int $maxDiscountCapVnd = null
    ): array {
        $normalizedLines = $this->normalizeCartLines($cartLines);
        $cartSubtotal = array_sum(array_column($normalizedLines, 'line_subtotal'));

        if (empty($normalizedLines)) {
            return [
                'cart_subtotal' => 0,
                'eligible_promotions' => [],
                'applied_promotions' => [],
                'total_discount_amount' => 0,
                'total_gift_value' => 0,
                'total_benefit_value' => 0,
                'gift_items' => [],
                'ineligible_reasons' => [],
            ];
        }

        $effectiveDiscountCap = $maxDiscountCapVnd !== null
            ? max(0, min($cartSubtotal, $maxDiscountCapVnd))
            : $cartSubtotal;

        $normalizedCustomer = $this->normalizeCustomerContext($customerContext);
        $eligiblePromotions = [];
        $ineligibleReasons = [];

        foreach ($promotionDefinitions as $rawDef) {
            $promo = $this->normalizePromotionDefinition($rawDef);
            if ($promo['id'] <= 0) {
                continue;
            }

            $conditionFailure = $this->checkGeneralConditions($promo, $normalizedCustomer, $evaluatedAt);
            if ($conditionFailure !== null) {
                $ineligibleReasons[$promo['id']] = $conditionFailure;
                continue;
            }

            $lineRemainings = array_column($normalizedLines, 'line_subtotal', 'index');
            $ruleEval = $this->evaluateRuleOnState(
                $promo,
                $normalizedLines,
                $lineRemainings,
                $cartSubtotal,
                $effectiveDiscountCap,
                $giftMarketPrices
            );

            if (!$ruleEval['eligible']) {
                $ineligibleReasons[$promo['id']] = $ruleEval['reason']
                    ?? sprintf('Giỏ hàng chưa đủ điều kiện áp dụng khuyến mãi "%s".', $promo['name']);
                continue;
            }

            $eligiblePromotions[] = [
                'id' => $promo['id'],
                'code' => $promo['code'],
                'name' => $promo['name'],
                'type' => $promo['type'],
                'is_stackable' => $promo['is_stackable'],
                'auto_apply' => $promo['auto_apply'],
                'priority' => $promo['priority'],
                'definition' => $promo,
                'discount_amount' => $ruleEval['discount_amount'],
                'gift_items' => $ruleEval['gift_items'],
                'gift_value' => $ruleEval['gift_value'],
                'benefit_value' => $ruleEval['discount_amount'] + $ruleEval['gift_value'],
                'meta' => $ruleEval['meta'],
            ];
        }

        // Filter candidates for optimization: auto_apply when null, or explicit IDs when array provided
        $selectedIdSet = $selectedPromotionIds !== null
            ? array_fill_keys(array_map('intval', $selectedPromotionIds), true)
            : null;

        $candidates = array_values(array_filter(
            $eligiblePromotions,
            static function (array $entry) use ($selectedIdSet): bool {
                if ($selectedIdSet === null) {
                    return (bool) $entry['auto_apply'];
                }

                return isset($selectedIdSet[(int) $entry['id']]);
            }
        ));

        $winningPlan = $this->selectOptimalPlan(
            $candidates,
            $normalizedLines,
            $cartSubtotal,
            $effectiveDiscountCap,
            $giftMarketPrices
        );

        $publicEligible = array_map(static function (array $entry): array {
            unset($entry['definition']);
            return $entry;
        }, $eligiblePromotions);

        return [
            'cart_subtotal' => $cartSubtotal,
            'eligible_promotions' => $publicEligible,
            'applied_promotions' => $winningPlan['applied_promotions'],
            'total_discount_amount' => $winningPlan['total_discount_amount'],
            'total_gift_value' => $winningPlan['total_gift_value'],
            'total_benefit_value' => $winningPlan['total_benefit_value'],
            'gift_items' => $winningPlan['gift_items'],
            'ineligible_reasons' => $ineligibleReasons,
        ];
    }

    /**
     * Evaluate a voucher definition against cart subtotal, remaining payable, and usage limits.
     *
     * @param array<string, mixed> $voucherDefinition
     * @return array{
     *     valid: bool,
     *     error_code: ?string,
     *     message: ?string,
     *     discount_amount: int,
     *     is_stackable: bool
     * }
     */
    public function evaluateVoucher(
        array $voucherDefinition,
        int $orderSubtotalVnd,
        int $payableAfterPromotionsVnd,
        CarbonImmutable $evaluatedAt,
        int $customerUsedCount = 0,
        bool $isWalkInCustomer = false
    ): array {
        $isActive = (bool) ($voucherDefinition['is_active'] ?? true);
        $isStackable = (bool) ($voucherDefinition['is_stackable'] ?? true);

        if (!$isActive) {
            return [
                'valid' => false,
                'error_code' => 'inactive',
                'message' => 'Mã giảm giá không tồn tại hoặc đã ngừng kích hoạt.',
                'discount_amount' => 0,
                'is_stackable' => $isStackable,
            ];
        }

        $startsAt = $this->parseDateTime($voucherDefinition['starts_at'] ?? null);
        if ($startsAt !== null && $evaluatedAt->lt($startsAt)) {
            return [
                'valid' => false,
                'error_code' => 'not_started',
                'message' => 'Mã giảm giá chưa đến thời gian có hiệu lực.',
                'discount_amount' => 0,
                'is_stackable' => $isStackable,
            ];
        }

        $endsAt = $this->parseDateTime($voucherDefinition['ends_at'] ?? null);
        if ($endsAt !== null && $evaluatedAt->gt($endsAt)) {
            return [
                'valid' => false,
                'error_code' => 'expired',
                'message' => 'Mã giảm giá đã hết hạn sử dụng.',
                'discount_amount' => 0,
                'is_stackable' => $isStackable,
            ];
        }

        $usageLimitTotal = isset($voucherDefinition['usage_limit_total']) && $voucherDefinition['usage_limit_total'] !== null
            ? (int) $voucherDefinition['usage_limit_total']
            : null;
        $usedCount = max(0, (int) ($voucherDefinition['used_count'] ?? 0));

        if ($usageLimitTotal !== null && $usedCount >= $usageLimitTotal) {
            return [
                'valid' => false,
                'error_code' => 'usage_limit_total',
                'message' => 'Mã giảm giá đã hết lượt sử dụng.',
                'discount_amount' => 0,
                'is_stackable' => $isStackable,
            ];
        }

        $usageLimitPerCustomer = isset($voucherDefinition['usage_limit_per_customer']) && $voucherDefinition['usage_limit_per_customer'] !== null
            ? (int) $voucherDefinition['usage_limit_per_customer']
            : null;

        if ($usageLimitPerCustomer !== null && $usageLimitPerCustomer > 0) {
            if ($isWalkInCustomer) {
                return [
                    'valid' => false,
                    'error_code' => 'customer_required',
                    'message' => 'Mã giảm giá này giới hạn lượt dùng theo từng khách hàng. Vui lòng chọn khách hàng cụ thể.',
                    'discount_amount' => 0,
                    'is_stackable' => $isStackable,
                ];
            }

            if ($customerUsedCount >= $usageLimitPerCustomer) {
                return [
                    'valid' => false,
                    'error_code' => 'usage_limit_per_customer',
                    'message' => 'Khách hàng đã sử dụng hết số lượt cho phép của mã giảm giá này.',
                    'discount_amount' => 0,
                    'is_stackable' => $isStackable,
                ];
            }
        }

        $minOrderAmount = max(0, (int) round((float) ($voucherDefinition['min_order_amount'] ?? 0)));
        if ($orderSubtotalVnd < $minOrderAmount) {
            return [
                'valid' => false,
                'error_code' => 'min_order_amount',
                'message' => sprintf(
                    'Đơn hàng chưa đạt giá trị tối thiểu %s ₫ để áp dụng mã giảm giá.',
                    number_format($minOrderAmount, 0, ',', '.')
                ),
                'discount_amount' => 0,
                'is_stackable' => $isStackable,
            ];
        }

        $discountBase = $isStackable
            ? max(0, $payableAfterPromotionsVnd)
            : max(0, $orderSubtotalVnd);

        $discountType = strtolower((string) ($voucherDefinition['discount_type'] ?? 'amount'));
        $discountValue = max(0.0, (float) ($voucherDefinition['discount_value'] ?? 0));
        $maxDiscount = isset($voucherDefinition['max_discount_amount']) && $voucherDefinition['max_discount_amount'] !== null
            ? max(0, (int) round((float) $voucherDefinition['max_discount_amount']))
            : null;

        if ($discountType === 'percent') {
            $pct = min(100.0, $discountValue);
            $discountAmount = (int) round($discountBase * $pct / 100);
            if ($maxDiscount !== null && $maxDiscount > 0) {
                $discountAmount = min($discountAmount, $maxDiscount);
            }
        } else {
            $discountAmount = (int) round($discountValue);
            if ($maxDiscount !== null && $maxDiscount > 0) {
                $discountAmount = min($discountAmount, $maxDiscount);
            }
        }

        $discountAmount = max(0, min($discountBase, $discountAmount));

        return [
            'valid' => true,
            'error_code' => null,
            'message' => null,
            'discount_amount' => $discountAmount,
            'is_stackable' => $isStackable,
        ];
    }

    /**
     * Compare every single non-stackable candidate against the sequential combination of all stackable
     * candidates (ordered by priority DESC, id ASC), selecting the plan with maximum customer benefit.
     *
     * @param array<int, array<string, mixed>> $candidates
     * @param array<int, array<string, mixed>> $normalizedLines
     * @param array<int, int> $giftMarketPrices
     * @return array<string, mixed>
     */
    private function selectOptimalPlan(
        array $candidates,
        array $normalizedLines,
        int $cartSubtotal,
        int $maxDiscountCap,
        array $giftMarketPrices
    ): array {
        $emptyPlan = [
            'applied_promotions' => [],
            'total_discount_amount' => 0,
            'total_gift_value' => 0,
            'total_benefit_value' => 0,
            'gift_items' => [],
            'max_priority' => PHP_INT_MIN,
            'min_id' => PHP_INT_MAX,
        ];

        if (empty($candidates)) {
            return $emptyPlan;
        }

        $stackableCandidates = [];
        $nonStackableCandidates = [];

        foreach ($candidates as $cand) {
            if ($cand['is_stackable']) {
                $stackableCandidates[] = $cand;
            } else {
                $nonStackableCandidates[] = $cand;
            }
        }

        $candidatePlans = [];

        // Plan 0: Combined stackable promotions ordered by priority DESC, id ASC
        if (!empty($stackableCandidates)) {
            usort($stackableCandidates, static function (array $a, array $b): int {
                $prioCmp = ((int) $b['priority']) <=> ((int) $a['priority']);
                if ($prioCmp !== 0) {
                    return $prioCmp;
                }

                return ((int) $a['id']) <=> ((int) $b['id']);
            });

            $lineRemainings = array_column($normalizedLines, 'line_subtotal', 'index');
            $remainingCap = $maxDiscountCap;
            $appliedList = [];
            $totalDisc = 0;
            $totalGiftVal = 0;
            $allGifts = [];
            $topPriority = PHP_INT_MIN;
            $minId = PHP_INT_MAX;

            foreach ($stackableCandidates as $cand) {
                $promoDef = $cand['definition'];
                $stepEval = $this->evaluateRuleOnState(
                    $promoDef,
                    $normalizedLines,
                    $lineRemainings,
                    $cartSubtotal,
                    $remainingCap,
                    $giftMarketPrices
                );

                if (!$stepEval['eligible']) {
                    continue;
                }

                $stepDisc = $stepEval['discount_amount'];
                $stepGiftVal = $stepEval['gift_value'];
                if ($stepDisc <= 0 && empty($stepEval['gift_items'])) {
                    continue;
                }

                foreach ($stepEval['line_deductions'] as $lineIdx => $deducted) {
                    $lineRemainings[$lineIdx] = max(0, ($lineRemainings[$lineIdx] ?? 0) - $deducted);
                }
                $remainingCap = max(0, $remainingCap - $stepDisc);

                $totalDisc += $stepDisc;
                $totalGiftVal += $stepGiftVal;
                foreach ($stepEval['gift_items'] as $gItem) {
                    $allGifts[] = $gItem;
                }

                $topPriority = max($topPriority, (int) $promoDef['priority']);
                $minId = min($minId, (int) $promoDef['id']);

                $appliedList[] = [
                    'id' => $promoDef['id'],
                    'code' => $promoDef['code'],
                    'name' => $promoDef['name'],
                    'type' => $promoDef['type'],
                    'is_stackable' => true,
                    'auto_apply' => $promoDef['auto_apply'],
                    'priority' => $promoDef['priority'],
                    'discount_amount' => $stepDisc,
                    'gift_items' => $stepEval['gift_items'],
                    'gift_value' => $stepGiftVal,
                    'benefit_value' => $stepDisc + $stepGiftVal,
                    'meta' => $stepEval['meta'],
                ];
            }

            if (!empty($appliedList)) {
                $candidatePlans[] = [
                    'applied_promotions' => $appliedList,
                    'total_discount_amount' => $totalDisc,
                    'total_gift_value' => $totalGiftVal,
                    'total_benefit_value' => $totalDisc + $totalGiftVal,
                    'gift_items' => $allGifts,
                    'max_priority' => $topPriority,
                    'min_id' => $minId,
                ];
            }
        }

        // Plans 1..K: Each non-stackable promotion evaluated standalone
        foreach ($nonStackableCandidates as $cand) {
            $promoDef = $cand['definition'];
            $disc = min($maxDiscountCap, (int) $cand['discount_amount']);
            $giftVal = (int) $cand['gift_value'];
            $benefit = $disc + $giftVal;

            if ($benefit <= 0 && empty($cand['gift_items'])) {
                continue;
            }

            $candidatePlans[] = [
                'applied_promotions' => [
                    [
                        'id' => $promoDef['id'],
                        'code' => $promoDef['code'],
                        'name' => $promoDef['name'],
                        'type' => $promoDef['type'],
                        'is_stackable' => false,
                        'auto_apply' => $promoDef['auto_apply'],
                        'priority' => $promoDef['priority'],
                        'discount_amount' => $disc,
                        'gift_items' => $cand['gift_items'],
                        'gift_value' => $giftVal,
                        'benefit_value' => $benefit,
                        'meta' => $cand['meta'],
                    ],
                ],
                'total_discount_amount' => $disc,
                'total_gift_value' => $giftVal,
                'total_benefit_value' => $benefit,
                'gift_items' => $cand['gift_items'],
                'max_priority' => (int) $promoDef['priority'],
                'min_id' => (int) $promoDef['id'],
            ];
        }

        if (empty($candidatePlans)) {
            return $emptyPlan;
        }

        usort($candidatePlans, static function (array $a, array $b): int {
            if ($b['total_benefit_value'] !== $a['total_benefit_value']) {
                return $b['total_benefit_value'] <=> $a['total_benefit_value'];
            }
            if ($b['total_discount_amount'] !== $a['total_discount_amount']) {
                return $b['total_discount_amount'] <=> $a['total_discount_amount'];
            }
            if ($b['max_priority'] !== $a['max_priority']) {
                return $b['max_priority'] <=> $a['max_priority'];
            }

            return $a['min_id'] <=> $b['min_id'];
        });

        return $candidatePlans[0];
    }

    /**
     * Evaluate one promotion's type-specific rules against current remaining cart state.
     *
     * @param array<string, mixed> $promo
     * @param array<int, array<string, mixed>> $lines
     * @param array<int, int> $lineRemainings
     * @param array<int, int> $giftMarketPrices
     * @return array{
     *     eligible: bool,
     *     reason: ?string,
     *     discount_amount: int,
     *     gift_items: array<int, array<string, mixed>>,
     *     gift_value: int,
     *     line_deductions: array<int, int>,
     *     meta: array<string, mixed>
     * }
     */
    private function evaluateRuleOnState(
        array $promo,
        array $lines,
        array $lineRemainings,
        int $cartSubtotal,
        int $remainingCap,
        array $giftMarketPrices
    ): array {
        return match ($promo['type']) {
            self::TYPE_ORDER_DISCOUNT => $this->evaluateOrderDiscount($promo, $lineRemainings, $cartSubtotal, $remainingCap),
            self::TYPE_PRODUCT_DISCOUNT => $this->evaluateProductDiscount($promo, $lines, $lineRemainings, $remainingCap),
            self::TYPE_BUY_X_GET_Y => $this->evaluateBuyXGetY($promo, $lines, $giftMarketPrices),
            default => [
                'eligible' => false,
                'reason' => sprintf('Loại khuyến mãi "%s" không hợp lệ.', $promo['type']),
                'discount_amount' => 0,
                'gift_items' => [],
                'gift_value' => 0,
                'line_deductions' => [],
                'meta' => [],
            ],
        };
    }

    /**
     * @param array<string, mixed> $promo
     * @param array<int, int> $lineRemainings
     * @return array<string, mixed>
     */
    private function evaluateOrderDiscount(
        array $promo,
        array $lineRemainings,
        int $cartSubtotal,
        int $remainingCap
    ): array {
        $rules = $promo['rules'];
        $tiers = [];

        if (!empty($rules['tiers']) && is_array($rules['tiers'])) {
            $tiers = $rules['tiers'];
        } elseif (isset($rules['discount_value'])) {
            $tiers = [
                [
                    'min_order_amount' => $rules['min_order_amount'] ?? 0,
                    'discount_type' => $rules['discount_type'] ?? 'amount',
                    'discount_value' => $rules['discount_value'],
                    'max_discount_amount' => $rules['max_discount_amount'] ?? null,
                ],
            ];
        }

        if (empty($tiers)) {
            return $this->ineligibleRuleResult(sprintf('Khuyến mãi "%s" chưa cấu hình mức giảm giá.', $promo['name']));
        }

        $qualifyingTiers = [];
        $lowestMinRequired = null;
        foreach ($tiers as $rawTier) {
            if (!is_array($rawTier)) {
                continue;
            }
            $minOrder = max(0, (int) round((float) ($rawTier['min_order_amount'] ?? 0)));
            $lowestMinRequired = $lowestMinRequired === null ? $minOrder : min($lowestMinRequired, $minOrder);
            if ($cartSubtotal >= $minOrder) {
                $qualifyingTiers[] = [
                    'min_order_amount' => $minOrder,
                    'discount_type' => strtolower((string) ($rawTier['discount_type'] ?? 'amount')),
                    'discount_value' => max(0.0, (float) ($rawTier['discount_value'] ?? 0)),
                    'max_discount_amount' => isset($rawTier['max_discount_amount']) && $rawTier['max_discount_amount'] !== null && $rawTier['max_discount_amount'] !== ''
                        ? max(0, (int) round((float) $rawTier['max_discount_amount']))
                        : null,
                ];
            }
        }

        if (empty($qualifyingTiers)) {
            return $this->ineligibleRuleResult(sprintf(
                'Đơn hàng cần tối thiểu %s ₫ để áp dụng "%s".',
                number_format((int) ($lowestMinRequired ?? 0), 0, ',', '.'),
                $promo['name']
            ));
        }

        $availableBase = min($remainingCap, array_sum($lineRemainings));
        if ($availableBase <= 0) {
            return $this->ineligibleRuleResult(sprintf('Đơn hàng không còn giá trị để giảm thêm cho "%s".', $promo['name']));
        }

        $bestTier = null;
        $bestDiscount = -1;

        foreach ($qualifyingTiers as $tier) {
            if ($tier['discount_type'] === 'percent') {
                $pct = min(100.0, $tier['discount_value']);
                $disc = (int) round($availableBase * $pct / 100);
                if ($tier['max_discount_amount'] !== null && $tier['max_discount_amount'] > 0) {
                    $disc = min($disc, $tier['max_discount_amount']);
                }
            } else {
                $disc = (int) round($tier['discount_value']);
                if ($tier['max_discount_amount'] !== null && $tier['max_discount_amount'] > 0) {
                    $disc = min($disc, $tier['max_discount_amount']);
                }
            }

            $disc = max(0, min($availableBase, $disc));

            if (
                $bestTier === null ||
                $tier['min_order_amount'] > $bestTier['min_order_amount'] ||
                ($tier['min_order_amount'] === $bestTier['min_order_amount'] && $disc > $bestDiscount)
            ) {
                $bestTier = $tier;
                $bestDiscount = $disc;
            }
        }

        if ($bestDiscount <= 0) {
            return $this->ineligibleRuleResult(sprintf('Số tiền giảm của "%s" bằng 0.', $promo['name']));
        }

        $lineDeductions = $this->allocateDiscountProportionally($lineRemainings, $bestDiscount);

        return [
            'eligible' => true,
            'reason' => null,
            'discount_amount' => $bestDiscount,
            'gift_items' => [],
            'gift_value' => 0,
            'line_deductions' => $lineDeductions,
            'meta' => [
                'matched_tier' => $bestTier,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $promo
     * @param array<int, array<string, mixed>> $lines
     * @param array<int, int> $lineRemainings
     * @return array<string, mixed>
     */
    private function evaluateProductDiscount(
        array $promo,
        array $lines,
        array $lineRemainings,
        int $remainingCap
    ): array {
        $rules = $promo['rules'];
        $targetProductIds = $this->extractIntList($rules, 'product_ids', 'product_id');
        $targetCategoryIds = $this->extractIntList($rules, 'category_ids', 'category_id');
        $hasFilter = !empty($targetProductIds) || !empty($targetCategoryIds);

        $matchedLines = [];
        $matchedQty = 0;
        $matchedRemainingMap = [];

        foreach ($lines as $line) {
            $idx = $line['index'];
            if ($hasFilter) {
                $matchesProduct = !empty($targetProductIds) && in_array($line['product_id'], $targetProductIds, true);
                $matchesCategory = !empty($targetCategoryIds) && $line['category_id'] > 0 && in_array($line['category_id'], $targetCategoryIds, true);
                if (!$matchesProduct && !$matchesCategory) {
                    continue;
                }
            }

            $matchedLines[] = $line;
            $matchedQty += $line['quantity'];
            $matchedRemainingMap[$idx] = $lineRemainings[$idx] ?? 0;
        }

        $minQty = max(1, (int) ($rules['min_quantity'] ?? 1));
        if (empty($matchedLines) || $matchedQty < $minQty) {
            return $this->ineligibleRuleResult(sprintf(
                'Chưa đủ sản phẩm áp dụng cho chương trình "%s".',
                $promo['name']
            ));
        }

        $matchedSubtotal = array_sum($matchedRemainingMap);
        $availableCap = min($remainingCap, $matchedSubtotal);
        if ($availableCap <= 0) {
            return $this->ineligibleRuleResult(sprintf(
                'Sản phẩm thuộc "%s" không còn giá trị để giảm thêm.',
                $promo['name']
            ));
        }

        $discountType = strtolower((string) ($rules['discount_type'] ?? 'percent'));
        $discountValue = max(0.0, (float) ($rules['discount_value'] ?? 0));
        $maxDiscount = isset($rules['max_discount_amount']) && $rules['max_discount_amount'] !== null && $rules['max_discount_amount'] !== ''
            ? max(0, (int) round((float) $rules['max_discount_amount']))
            : null;
        $applyPerUnit = array_key_exists('apply_per_unit', $rules)
            ? (bool) $rules['apply_per_unit']
            : true;

        if ($discountType === 'percent') {
            $pct = min(100.0, $discountValue);
            $rawDisc = (int) round($matchedSubtotal * $pct / 100);
        } else {
            $unitDisc = (int) round($discountValue);
            $rawDisc = $applyPerUnit ? ($unitDisc * $matchedQty) : $unitDisc;
        }

        if ($maxDiscount !== null && $maxDiscount > 0) {
            $rawDisc = min($rawDisc, $maxDiscount);
        }

        $finalDiscount = max(0, min($availableCap, $rawDisc));
        if ($finalDiscount <= 0) {
            return $this->ineligibleRuleResult(sprintf('Số tiền giảm của "%s" bằng 0.', $promo['name']));
        }

        $lineDeductions = $this->allocateDiscountProportionally($matchedRemainingMap, $finalDiscount);

        return [
            'eligible' => true,
            'reason' => null,
            'discount_amount' => $finalDiscount,
            'gift_items' => [],
            'gift_value' => 0,
            'line_deductions' => $lineDeductions,
            'meta' => [
                'matched_quantity' => $matchedQty,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $promo
     * @param array<int, array<string, mixed>> $lines
     * @param array<int, int> $giftMarketPrices
     * @return array<string, mixed>
     */
    private function evaluateBuyXGetY(
        array $promo,
        array $lines,
        array $giftMarketPrices
    ): array {
        $rules = $promo['rules'];
        $buyProductIds = $this->extractIntList($rules, 'buy_product_ids', 'buy_product_id');
        $buyCategoryIds = $this->extractIntList($rules, 'buy_category_ids', 'buy_category_id');
        $hasFilter = !empty($buyProductIds) || !empty($buyCategoryIds);

        $buyQtyRequired = max(1, (int) ($rules['buy_quantity'] ?? 1));
        $giftProductId = (int) ($rules['gift_product_id'] ?? $rules['get_product_id'] ?? 0);
        $giftVariantId = !empty($rules['gift_variant_id']) ? (int) $rules['gift_variant_id'] : null;
        $giftQtyPerCycle = max(1, (int) ($rules['gift_quantity'] ?? $rules['get_quantity'] ?? 1));
        $maxCycles = isset($rules['max_cycles']) && $rules['max_cycles'] !== null && (int) $rules['max_cycles'] > 0
            ? (int) $rules['max_cycles']
            : null;

        if ($giftProductId <= 0) {
            return $this->ineligibleRuleResult(sprintf('Khuyến mãi "%s" chưa chọn sản phẩm tặng.', $promo['name']));
        }

        $matchedBuyQty = 0;
        foreach ($lines as $line) {
            if ($hasFilter) {
                $matchesProduct = !empty($buyProductIds) && in_array($line['product_id'], $buyProductIds, true);
                $matchesCategory = !empty($buyCategoryIds) && $line['category_id'] > 0 && in_array($line['category_id'], $buyCategoryIds, true);
                if (!$matchesProduct && !$matchesCategory) {
                    continue;
                }
            }
            $matchedBuyQty += $line['quantity'];
        }

        $cycles = intdiv($matchedBuyQty, $buyQtyRequired);
        if ($maxCycles !== null) {
            $cycles = min($cycles, $maxCycles);
        }

        if ($cycles <= 0) {
            return $this->ineligibleRuleResult(sprintf(
                'Cần mua ít nhất %d sản phẩm hợp lệ để nhận quà tặng "%s".',
                $buyQtyRequired,
                $promo['name']
            ));
        }

        $totalGiftQty = $cycles * $giftQtyPerCycle;
        $marketUnitPrice = isset($rules['gift_unit_price']) && $rules['gift_unit_price'] !== null
            ? max(0, (int) round((float) $rules['gift_unit_price']))
            : max(0, (int) ($giftMarketPrices[$giftProductId] ?? 0));

        if ($marketUnitPrice === 0 && isset($giftMarketPrices[$giftProductId])) {
            $marketUnitPrice = max(0, (int) $giftMarketPrices[$giftProductId]);
        }

        $giftValue = $totalGiftQty * $marketUnitPrice;
        $giftItem = [
            'promotion_id' => $promo['id'],
            'promotion_name' => $promo['name'],
            'product_id' => $giftProductId,
            'variant_id' => $giftVariantId,
            'product_name' => isset($rules['gift_product_name']) ? (string) $rules['gift_product_name'] : null,
            'quantity' => $totalGiftQty,
            'market_unit_price' => $marketUnitPrice,
            'gift_value' => $giftValue,
        ];

        return [
            'eligible' => true,
            'reason' => null,
            'discount_amount' => 0,
            'gift_items' => [$giftItem],
            'gift_value' => $giftValue,
            'line_deductions' => [],
            'meta' => [
                'cycles' => $cycles,
                'gift_product_id' => $giftProductId,
                'gift_variant_id' => $giftVariantId,
                'gift_quantity' => $totalGiftQty,
                'gift_market_unit_price' => $marketUnitPrice,
            ],
        ];
    }

    /**
     * Check active flag, date range, daily time window, day of week, customer group, and usage limit.
     *
     * @param array<string, mixed> $promo
     * @param array<string, mixed> $customer
     */
    private function checkGeneralConditions(
        array $promo,
        array $customer,
        CarbonImmutable $evaluatedAt
    ): ?string {
        if (!$promo['is_active']) {
            return sprintf('Chương trình khuyến mãi "%s" đã tạm ngưng.', $promo['name']);
        }

        if ($promo['usage_limit'] !== null && $promo['used_count'] >= $promo['usage_limit']) {
            return sprintf('Chương trình khuyến mãi "%s" đã hết lượt áp dụng.', $promo['name']);
        }

        if ($promo['starts_at'] !== null && $evaluatedAt->lt($promo['starts_at'])) {
            return sprintf('Chương trình khuyến mãi "%s" chưa đến ngày áp dụng.', $promo['name']);
        }

        if ($promo['ends_at'] !== null && $evaluatedAt->gt($promo['ends_at'])) {
            return sprintf('Chương trình khuyến mãi "%s" đã hết thời hạn áp dụng.', $promo['name']);
        }

        if ($promo['time_from'] !== null || $promo['time_to'] !== null) {
            $currentTime = $evaluatedAt->format('H:i');
            $from = $promo['time_from'];
            $to = $promo['time_to'];

            if ($from !== null && $to !== null) {
                $inWindow = $from <= $to
                    ? ($currentTime >= $from && $currentTime <= $to)
                    : ($currentTime >= $from || $currentTime <= $to);
                if (!$inWindow) {
                    return sprintf(
                        'Chương trình khuyến mãi "%s" chỉ áp dụng trong khung giờ %s - %s.',
                        $promo['name'],
                        $from,
                        $to
                    );
                }
            } elseif ($from !== null && $currentTime < $from) {
                return sprintf('Chương trình khuyến mãi "%s" chỉ áp dụng từ %s.', $promo['name'], $from);
            } elseif ($to !== null && $currentTime > $to) {
                return sprintf('Chương trình khuyến mãi "%s" chỉ áp dụng đến %s.', $promo['name'], $to);
            }
        }

        if (!empty($promo['days_of_week'])) {
            $dayOfWeek = $evaluatedAt->dayOfWeek; // 0 (Sunday) .. 6 (Saturday)
            if (!in_array($dayOfWeek, $promo['days_of_week'], true)) {
                return sprintf('Chương trình khuyến mãi "%s" không áp dụng vào thứ hiện tại.', $promo['name']);
            }
        }

        if (!empty($promo['customer_group_ids'])) {
            if ($customer['is_walk_in'] || $customer['customer_group_id'] === null) {
                return sprintf('Chương trình khuyến mãi "%s" chỉ dành cho nhóm khách hàng chỉ định.', $promo['name']);
            }
            if (!in_array($customer['customer_group_id'], $promo['customer_group_ids'], true)) {
                return sprintf('Nhóm khách hàng hiện tại không thuộc phạm vi của "%s".', $promo['name']);
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $cartLines
     * @return array<int, array<string, mixed>>
     */
    private function normalizeCartLines(array $cartLines): array
    {
        $normalized = [];
        foreach (array_values($cartLines) as $idx => $raw) {
            if (!is_array($raw)) {
                continue;
            }
            if (!empty($raw['is_gift'])) {
                continue;
            }
            $productId = (int) ($raw['product_id'] ?? $raw['id'] ?? 0);
            $qty = (int) ($raw['quantity'] ?? 0);
            if ($productId <= 0 || $qty <= 0) {
                continue;
            }

            $unitPrice = max(0, (int) round((float) ($raw['unit_price'] ?? $raw['price'] ?? 0)));
            $lineSubTotal = array_key_exists('line_subtotal', $raw) || array_key_exists('sub_total', $raw)
                ? max(0, (int) round((float) ($raw['line_subtotal'] ?? $raw['sub_total'] ?? 0)))
                : ($unitPrice * $qty);

            $normalized[] = [
                'index' => $idx,
                'product_id' => $productId,
                'category_id' => (int) ($raw['category_id'] ?? 0),
                'variant_id' => !empty($raw['variant_id']) ? (int) $raw['variant_id'] : null,
                'product_unit_id' => !empty($raw['product_unit_id']) ? (int) $raw['product_unit_id'] : null,
                'unit_ratio' => max(1, (int) ($raw['unit_ratio'] ?? 1)),
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'line_subtotal' => $lineSubTotal,
            ];
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $context
     * @return array{customer_id: int, customer_group_id: ?int, is_walk_in: bool}
     */
    private function normalizeCustomerContext(array $context): array
    {
        $customerId = (int) ($context['customer_id'] ?? $context['id'] ?? 1);
        $groupId = !empty($context['customer_group_id']) ? (int) $context['customer_group_id'] : null;
        $isWalkIn = array_key_exists('is_walk_in', $context)
            ? (bool) $context['is_walk_in']
            : ($customerId <= 1);

        return [
            'customer_id' => $customerId,
            'customer_group_id' => $isWalkIn ? null : $groupId,
            'is_walk_in' => $isWalkIn,
        ];
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function normalizePromotionDefinition(array $raw): array
    {
        $days = [];
        if (isset($raw['days_of_week']) && is_array($raw['days_of_week'])) {
            foreach ($raw['days_of_week'] as $d) {
                if ($d === '' || $d === null) {
                    continue;
                }
                $dayInt = (int) $d;
                if ($dayInt === 7) {
                    $dayInt = 0;
                }
                if ($dayInt >= 0 && $dayInt <= 6) {
                    $days[$dayInt] = $dayInt;
                }
            }
        }

        $groupIds = [];
        if (isset($raw['customer_group_ids']) && is_array($raw['customer_group_ids'])) {
            foreach ($raw['customer_group_ids'] as $gid) {
                $gidInt = (int) $gid;
                if ($gidInt > 0) {
                    $groupIds[$gidInt] = $gidInt;
                }
            }
        }

        $rules = $raw['rules'] ?? [];
        if (is_string($rules)) {
            $decoded = json_decode($rules, true);
            $rules = is_array($decoded) ? $decoded : [];
        }

        return [
            'id' => (int) ($raw['id'] ?? 0),
            'code' => isset($raw['code']) && trim((string) $raw['code']) !== '' ? trim((string) $raw['code']) : null,
            'name' => trim((string) ($raw['name'] ?? 'Khuyến mãi')),
            'type' => trim((string) ($raw['type'] ?? '')),
            'rules' => is_array($rules) ? $rules : [],
            'starts_at' => $this->parseDateTime($raw['starts_at'] ?? null),
            'ends_at' => $this->parseDateTime($raw['ends_at'] ?? null),
            'time_from' => $this->normalizeTime($raw['time_from'] ?? null),
            'time_to' => $this->normalizeTime($raw['time_to'] ?? null),
            'days_of_week' => array_values($days),
            'customer_group_ids' => array_values($groupIds),
            'usage_limit' => isset($raw['usage_limit']) && $raw['usage_limit'] !== null && $raw['usage_limit'] !== ''
                ? (int) $raw['usage_limit']
                : null,
            'used_count' => max(0, (int) ($raw['used_count'] ?? 0)),
            'is_stackable' => (bool) ($raw['is_stackable'] ?? false),
            'auto_apply' => array_key_exists('auto_apply', $raw) ? (bool) $raw['auto_apply'] : true,
            'priority' => (int) ($raw['priority'] ?? 0),
            'is_active' => array_key_exists('is_active', $raw) ? (bool) $raw['is_active'] : true,
        ];
    }

    private function parseDateTime(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof CarbonImmutable) {
            return $value;
        }
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        return CarbonImmutable::parse((string) $value);
    }

    private function normalizeTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $trimmed, $m)) {
            $h = max(0, min(23, (int) $m[1]));
            $min = max(0, min(59, (int) $m[2]));
            return sprintf('%02d:%02d', $h, $min);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $rules
     * @return array<int, int>
     */
    private function extractIntList(array $rules, string $pluralKey, string $singularKey): array
    {
        $ids = [];
        if (!empty($rules[$pluralKey]) && is_array($rules[$pluralKey])) {
            foreach ($rules[$pluralKey] as $v) {
                $id = (int) $v;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        }
        if (!empty($rules[$singularKey])) {
            $single = (int) $rules[$singularKey];
            if ($single > 0) {
                $ids[$single] = $single;
            }
        }

        return array_values($ids);
    }

    /**
     * @param array<int, int> $lineBalances
     * @return array<int, int>
     */
    private function allocateDiscountProportionally(array $lineBalances, int $totalDiscount): array
    {
        $sum = array_sum($lineBalances);
        if ($sum <= 0 || $totalDiscount <= 0) {
            return [];
        }

        $target = min($sum, $totalDiscount);
        $deductions = [];
        $allocated = 0;
        $positiveKeys = array_keys(array_filter($lineBalances, static fn (int $b): bool => $b > 0));
        $lastKey = !empty($positiveKeys) ? end($positiveKeys) : null;

        foreach ($lineBalances as $idx => $bal) {
            if ($bal <= 0) {
                continue;
            }
            if ($idx === $lastKey) {
                $deduct = max(0, min($bal, $target - $allocated));
            } else {
                $deduct = (int) round($target * $bal / $sum);
                $deduct = max(0, min($bal, $deduct));
                $allocated += $deduct;
            }
            if ($deduct > 0) {
                $deductions[$idx] = $deduct;
            }
        }

        return $deductions;
    }

    /**
     * @return array{
     *     eligible: bool,
     *     reason: string,
     *     discount_amount: int,
     *     gift_items: array<int, mixed>,
     *     gift_value: int,
     *     line_deductions: array<int, int>,
     *     meta: array<string, mixed>
     * }
     */
    private function ineligibleRuleResult(string $reason): array
    {
        return [
            'eligible' => false,
            'reason' => $reason,
            'discount_amount' => 0,
            'gift_items' => [],
            'gift_value' => 0,
            'line_deductions' => [],
            'meta' => [],
        ];
    }
}
