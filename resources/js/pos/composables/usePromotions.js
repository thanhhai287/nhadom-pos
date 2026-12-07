/**
 * Pure JS Promotion evaluation engine mirroring PHP Modules\Sale\Services\PromotionEngine 1:1.
 * All monetary amounts are whole VND integers.
 */

function parseIsoOrNull(val) {
    if (!val) {
        return null;
    }
    const ms = Date.parse(val);
    return Number.isFinite(ms) ? ms : null;
}

function normalizeHhMm(raw) {
    if (!raw) {
        return null;
    }
    const match = String(raw)
        .trim()
        .match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);
    if (!match) {
        return null;
    }
    const h = Math.max(0, Math.min(23, Number.parseInt(match[1], 10)));
    const m = Math.max(0, Math.min(59, Number.parseInt(match[2], 10)));
    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

function formatDateHhMm(dateObj) {
    const h = String(dateObj.getHours()).padStart(2, '0');
    const m = String(dateObj.getMinutes()).padStart(2, '0');
    return `${h}:${m}`;
}

function extractIntList(rules, pluralKey, singularKey) {
    const set = new Set();
    if (Array.isArray(rules?.[pluralKey])) {
        for (const v of rules[pluralKey]) {
            const n = Number.parseInt(v, 10);
            if (Number.isFinite(n) && n > 0) {
                set.add(n);
            }
        }
    }
    if (rules?.[singularKey]) {
        const s = Number.parseInt(rules[singularKey], 10);
        if (Number.isFinite(s) && s > 0) {
            set.add(s);
        }
    }
    return Array.from(set);
}

function allocateProportionally(lineBalances, totalDiscount) {
    const entries = Object.entries(lineBalances).map(([k, v]) => [Number(k), Math.max(0, Number(v) || 0)]);
    const sum = entries.reduce((acc, [, v]) => acc + v, 0);
    if (sum <= 0 || totalDiscount <= 0) {
        return {};
    }

    const target = Math.min(sum, totalDiscount);
    const positiveEntries = entries.filter(([, v]) => v > 0);
    const lastKey = positiveEntries.length > 0 ? positiveEntries[positiveEntries.length - 1][0] : null;
    const deductions = {};
    let allocated = 0;

    for (const [idx, bal] of positiveEntries) {
        let deduct = 0;
        if (idx === lastKey) {
            deduct = Math.max(0, Math.min(bal, target - allocated));
        } else {
            deduct = Math.max(0, Math.min(bal, Math.round((target * bal) / sum)));
            allocated += deduct;
        }
        if (deduct > 0) {
            deductions[idx] = deduct;
        }
    }

    return deductions;
}

function checkGeneralConditions(promo, customer, nowDate) {
    if (promo.is_active === false) {
        return false;
    }

    if (
        promo.usage_limit !== null &&
        promo.usage_limit !== undefined &&
        promo.usage_limit !== '' &&
        Number(promo.used_count || 0) >= Number(promo.usage_limit)
    ) {
        return false;
    }

    const nowMs = nowDate.getTime();
    const startsMs = parseIsoOrNull(promo.starts_at);
    if (startsMs !== null && nowMs < startsMs) {
        return false;
    }
    const endsMs = parseIsoOrNull(promo.ends_at);
    if (endsMs !== null && nowMs > endsMs) {
        return false;
    }

    const from = normalizeHhMm(promo.time_from);
    const to = normalizeHhMm(promo.time_to);
    if (from || to) {
        const cur = formatDateHhMm(nowDate);
        if (from && to) {
            const ok = from <= to ? cur >= from && cur <= to : cur >= from || cur <= to;
            if (!ok) {
                return false;
            }
        } else if (from && cur < from) {
            return false;
        } else if (to && cur > to) {
            return false;
        }
    }

    if (Array.isArray(promo.days_of_week) && promo.days_of_week.length > 0) {
        const normalizedDays = promo.days_of_week.map((d) => {
            const n = Number.parseInt(d, 10);
            return n === 7 ? 0 : n;
        });
        if (!normalizedDays.includes(nowDate.getDay())) {
            return false;
        }
    }

    if (Array.isArray(promo.customer_group_ids) && promo.customer_group_ids.length > 0) {
        const isWalkIn = !customer || Number(customer.id) <= 1;
        const custGroupId = !isWalkIn && customer.customer_group_id ? Number(customer.customer_group_id) : null;
        if (!custGroupId) {
            return false;
        }
        const allowedGroups = promo.customer_group_ids.map((g) => Number.parseInt(g, 10));
        if (!allowedGroups.includes(custGroupId)) {
            return false;
        }
    }

    return true;
}

function evaluateRuleOnState(promo, lines, lineRemainings, cartSubtotal, remainingCap, productLookup = {}) {
    const rules = promo.rules && typeof promo.rules === 'object' ? promo.rules : {};

    if (promo.type === 'order_discount') {
        let rawTiers = [];
        if (Array.isArray(rules.tiers) && rules.tiers.length > 0) {
            rawTiers = rules.tiers;
        } else if (rules.discount_value !== undefined) {
            rawTiers = [
                {
                    min_order_amount: rules.min_order_amount ?? 0,
                    discount_type: rules.discount_type ?? 'amount',
                    discount_value: rules.discount_value,
                    max_discount_amount: rules.max_discount_amount ?? null,
                },
            ];
        }

        const qualifying = rawTiers
            .filter((t) => t && cartSubtotal >= Math.max(0, Math.round(Number(t.min_order_amount) || 0)))
            .map((t) => ({
                min_order_amount: Math.max(0, Math.round(Number(t.min_order_amount) || 0)),
                discount_type: String(t.discount_type || 'amount').toLowerCase(),
                discount_value: Math.max(0, Number(t.discount_value) || 0),
                max_discount_amount:
                    t.max_discount_amount !== null && t.max_discount_amount !== undefined && t.max_discount_amount !== ''
                        ? Math.max(0, Math.round(Number(t.max_discount_amount) || 0))
                        : null,
            }));

        if (qualifying.length === 0) {
            return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
        }

        const sumRemaining = Object.values(lineRemainings).reduce((acc, v) => acc + v, 0);
        const availableBase = Math.min(remainingCap, sumRemaining);
        if (availableBase <= 0) {
            return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
        }

        let bestTier = null;
        let bestDisc = -1;
        for (const tier of qualifying) {
            let disc =
                tier.discount_type === 'percent'
                    ? Math.round((availableBase * Math.min(100, tier.discount_value)) / 100)
                    : Math.round(tier.discount_value);
            if (tier.max_discount_amount && tier.max_discount_amount > 0) {
                disc = Math.min(disc, tier.max_discount_amount);
            }
            disc = Math.max(0, Math.min(availableBase, disc));
            if (
                bestTier === null ||
                tier.min_order_amount > bestTier.min_order_amount ||
                (tier.min_order_amount === bestTier.min_order_amount && disc > bestDisc)
            ) {
                bestTier = tier;
                bestDisc = disc;
            }
        }

        if (bestDisc <= 0) {
            return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
        }

        return {
            eligible: true,
            discount_amount: bestDisc,
            gift_items: [],
            gift_value: 0,
            line_deductions: allocateProportionally(lineRemainings, bestDisc),
        };
    }

    if (promo.type === 'product_discount') {
        const targetPids = extractIntList(rules, 'product_ids', 'product_id');
        const targetCids = extractIntList(rules, 'category_ids', 'category_id');
        const hasFilter = targetPids.length > 0 || targetCids.length > 0;

        let matchedQty = 0;
        const matchedMap = {};
        for (const line of lines) {
            if (hasFilter) {
                const matchP = targetPids.includes(line.product_id);
                const matchC = line.category_id > 0 && targetCids.includes(line.category_id);
                if (!matchP && !matchC) {
                    continue;
                }
            }
            matchedQty += line.quantity;
            matchedMap[line.index] = lineRemainings[line.index] ?? 0;
        }

        const minQty = Math.max(1, Number.parseInt(rules.min_quantity, 10) || 1);
        if (matchedQty < minQty) {
            return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
        }

        const matchedSubtotal = Object.values(matchedMap).reduce((acc, v) => acc + v, 0);
        const availableCap = Math.min(remainingCap, matchedSubtotal);
        if (availableCap <= 0) {
            return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
        }

        const discType = String(rules.discount_type || 'percent').toLowerCase();
        const discVal = Math.max(0, Number(rules.discount_value) || 0);
        const applyPerUnit = rules.apply_per_unit !== undefined ? Boolean(rules.apply_per_unit) : true;
        let rawDisc =
            discType === 'percent'
                ? Math.round((matchedSubtotal * Math.min(100, discVal)) / 100)
                : applyPerUnit
                  ? Math.round(discVal) * matchedQty
                  : Math.round(discVal);

        if (rules.max_discount_amount && Number(rules.max_discount_amount) > 0) {
            rawDisc = Math.min(rawDisc, Math.round(Number(rules.max_discount_amount)));
        }

        const finalDisc = Math.max(0, Math.min(availableCap, rawDisc));
        if (finalDisc <= 0) {
            return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
        }

        return {
            eligible: true,
            discount_amount: finalDisc,
            gift_items: [],
            gift_value: 0,
            line_deductions: allocateProportionally(matchedMap, finalDisc),
        };
    }

    if (promo.type === 'buy_x_get_y') {
        const buyPids = extractIntList(rules, 'buy_product_ids', 'buy_product_id');
        const buyCids = extractIntList(rules, 'buy_category_ids', 'buy_category_id');
        const hasFilter = buyPids.length > 0 || buyCids.length > 0;

        const buyQtyRequired = Math.max(1, Number.parseInt(rules.buy_quantity, 10) || 1);
        const giftProductId = Number.parseInt(rules.gift_product_id ?? rules.get_product_id, 10) || 0;
        const giftVariantId = rules.gift_variant_id ? Number.parseInt(rules.gift_variant_id, 10) : null;
        const giftQtyPerCycle = Math.max(1, Number.parseInt(rules.gift_quantity ?? rules.get_quantity, 10) || 1);
        const maxCycles =
            rules.max_cycles && Number.parseInt(rules.max_cycles, 10) > 0
                ? Number.parseInt(rules.max_cycles, 10)
                : null;

        if (giftProductId <= 0) {
            return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
        }

        let matchedBuyQty = 0;
        for (const line of lines) {
            if (hasFilter) {
                const matchP = buyPids.includes(line.product_id);
                const matchC = line.category_id > 0 && buyCids.includes(line.category_id);
                if (!matchP && !matchC) {
                    continue;
                }
            }
            matchedBuyQty += line.quantity;
        }

        let cycles = Math.floor(matchedBuyQty / buyQtyRequired);
        if (maxCycles !== null) {
            cycles = Math.min(cycles, maxCycles);
        }
        if (cycles <= 0) {
            return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
        }

        const totalGiftQty = cycles * giftQtyPerCycle;
        const catalogGift = productLookup[giftProductId] || null;
        const marketUnitPrice =
            rules.gift_unit_price !== undefined && rules.gift_unit_price !== null
                ? Math.max(0, Math.round(Number(rules.gift_unit_price) || 0))
                : Math.max(0, Math.round(Number(catalogGift?.product_price) || 0));

        const giftValue = totalGiftQty * marketUnitPrice;
        return {
            eligible: true,
            discount_amount: 0,
            gift_items: [
                {
                    promotion_id: Number(promo.id),
                    promotion_name: String(promo.name || 'Khuyến mãi'),
                    product_id: giftProductId,
                    variant_id: giftVariantId,
                    product_name:
                        rules.gift_product_name ||
                        catalogGift?.product_name ||
                        `Sản phẩm tặng #${giftProductId}`,
                    unit_name: rules.gift_product_unit || catalogGift?.unit || '',
                    quantity: totalGiftQty,
                    market_unit_price: marketUnitPrice,
                    gift_value: giftValue,
                },
            ],
            gift_value: giftValue,
            line_deductions: {},
        };
    }

    return { eligible: false, discount_amount: 0, gift_items: [], gift_value: 0, line_deductions: {} };
}

export function evaluateCartPromotions({
    items = [],
    customer = null,
    promotions = [],
    selectedPromotionIds = null,
    maxDiscountCap = null,
    productLookup = {},
    nowDate = new Date(),
} = {}) {
    const empty = {
        eligiblePromotions: [],
        appliedPromotions: [],
        totalDiscountAmount: 0,
        totalGiftValue: 0,
        totalBenefitValue: 0,
        giftItems: [],
    };

    if (!Array.isArray(items) || items.length === 0 || !Array.isArray(promotions) || promotions.length === 0) {
        return empty;
    }

    const lines = [];
    items.forEach((raw, idx) => {
        if (!raw || raw.is_gift) {
            return;
        }
        const pid = Number(raw.id ?? raw.product_id) || 0;
        const qty = Math.max(1, Number.parseInt(raw.quantity, 10) || 1);
        if (pid <= 0) {
            return;
        }
        const unitPrice = Math.max(0, Math.round(Number(raw.product_price ?? raw.unit_price) || 0));
        const gross = unitPrice * qty;
        let manualDisc = 0;
        if (raw.discount && Number(raw.discount.value) > 0) {
            manualDisc =
                raw.discount.type === 'percent'
                    ? Math.round((gross * Number(raw.discount.value)) / 100)
                    : Math.round(Number(raw.discount.value));
        }
        const lineSubtotal =
            raw.line_subtotal !== undefined
                ? Math.max(0, Math.round(Number(raw.line_subtotal) || 0))
                : Math.max(0, gross - manualDisc);
        const catId = Number(raw.category_id || productLookup[pid]?.category_id || 0);

        lines.push({
            index: idx,
            product_id: pid,
            category_id: catId,
            quantity: qty,
            unit_price: unitPrice,
            line_subtotal: lineSubtotal,
        });
    });

    if (lines.length === 0) {
        return empty;
    }

    const cartSubtotal = lines.reduce((sum, l) => sum + l.line_subtotal, 0);
    const effectiveCap =
        maxDiscountCap !== null && maxDiscountCap !== undefined
            ? Math.max(0, Math.min(cartSubtotal, Math.round(Number(maxDiscountCap) || 0)))
            : cartSubtotal;

    const baseRemainings = {};
    for (const l of lines) {
        baseRemainings[l.index] = l.line_subtotal;
    }

    const eligiblePromotions = [];
    for (const rawPromo of promotions) {
        if (!rawPromo || !Number(rawPromo.id)) {
            continue;
        }
        if (!checkGeneralConditions(rawPromo, customer, nowDate)) {
            continue;
        }

        const evalRes = evaluateRuleOnState(
            rawPromo,
            lines,
            { ...baseRemainings },
            cartSubtotal,
            effectiveCap,
            productLookup
        );
        if (!evalRes.eligible) {
            continue;
        }

        eligiblePromotions.push({
            id: Number(rawPromo.id),
            code: rawPromo.code || null,
            name: String(rawPromo.name || 'Khuyến mãi'),
            type: String(rawPromo.type || ''),
            is_stackable: Boolean(rawPromo.is_stackable),
            auto_apply: rawPromo.auto_apply !== undefined ? Boolean(rawPromo.auto_apply) : true,
            priority: Number(rawPromo.priority) || 0,
            definition: rawPromo,
            discount_amount: evalRes.discount_amount,
            gift_items: evalRes.gift_items,
            gift_value: evalRes.gift_value,
            benefit_value: evalRes.discount_amount + evalRes.gift_value,
        });
    }

    if (eligiblePromotions.length === 0) {
        return empty;
    }

    const selectedSet = Array.isArray(selectedPromotionIds)
        ? new Set(selectedPromotionIds.map((id) => Number(id)))
        : null;

    const candidates = eligiblePromotions.filter((entry) =>
        selectedSet === null ? entry.auto_apply : selectedSet.has(entry.id)
    );

    const stackable = candidates.filter((c) => c.is_stackable);
    const nonStackable = candidates.filter((c) => !c.is_stackable);
    const plans = [];

    if (stackable.length > 0) {
        const sortedStackable = [...stackable].sort((a, b) => {
            if (b.priority !== a.priority) {
                return b.priority - a.priority;
            }
            return a.id - b.id;
        });

        const runningRemainings = { ...baseRemainings };
        let runningCap = effectiveCap;
        const applied = [];
        let totalDisc = 0;
        let totalGiftVal = 0;
        const gifts = [];
        let maxPriority = Number.MIN_SAFE_INTEGER;
        let minId = Number.MAX_SAFE_INTEGER;

        for (const cand of sortedStackable) {
            const step = evaluateRuleOnState(
                cand.definition,
                lines,
                runningRemainings,
                cartSubtotal,
                runningCap,
                productLookup
            );
            if (!step.eligible || (step.discount_amount <= 0 && step.gift_items.length === 0)) {
                continue;
            }

            for (const [k, deduct] of Object.entries(step.line_deductions)) {
                runningRemainings[k] = Math.max(0, (runningRemainings[k] || 0) - deduct);
            }
            runningCap = Math.max(0, runningCap - step.discount_amount);
            totalDisc += step.discount_amount;
            totalGiftVal += step.gift_value;
            gifts.push(...step.gift_items);
            maxPriority = Math.max(maxPriority, cand.priority);
            minId = Math.min(minId, cand.id);

            applied.push({
                id: cand.id,
                code: cand.code,
                name: cand.name,
                type: cand.type,
                is_stackable: true,
                auto_apply: cand.auto_apply,
                priority: cand.priority,
                discount_amount: step.discount_amount,
                gift_items: step.gift_items,
                gift_value: step.gift_value,
                benefit_value: step.discount_amount + step.gift_value,
            });
        }

        if (applied.length > 0) {
            plans.push({
                appliedPromotions: applied,
                totalDiscountAmount: totalDisc,
                totalGiftValue: totalGiftVal,
                totalBenefitValue: totalDisc + totalGiftVal,
                giftItems: gifts,
                maxPriority,
                minId,
            });
        }
    }

    for (const cand of nonStackable) {
        const disc = Math.min(effectiveCap, cand.discount_amount);
        const benefit = disc + cand.gift_value;
        if (benefit <= 0 && cand.gift_items.length === 0) {
            continue;
        }
        plans.push({
            appliedPromotions: [
                {
                    id: cand.id,
                    code: cand.code,
                    name: cand.name,
                    type: cand.type,
                    is_stackable: false,
                    auto_apply: cand.auto_apply,
                    priority: cand.priority,
                    discount_amount: disc,
                    gift_items: cand.gift_items,
                    gift_value: cand.gift_value,
                    benefit_value: benefit,
                },
            ],
            totalDiscountAmount: disc,
            totalGiftValue: cand.gift_value,
            totalBenefitValue: benefit,
            giftItems: cand.gift_items,
            maxPriority: cand.priority,
            minId: cand.id,
        });
    }

    const publicEligible = eligiblePromotions.map(({ definition, ...rest }) => rest);

    if (plans.length === 0) {
        return {
            ...empty,
            eligiblePromotions: publicEligible,
        };
    }

    plans.sort((a, b) => {
        if (b.totalBenefitValue !== a.totalBenefitValue) {
            return b.totalBenefitValue - a.totalBenefitValue;
        }
        if (b.totalDiscountAmount !== a.totalDiscountAmount) {
            return b.totalDiscountAmount - a.totalDiscountAmount;
        }
        if (b.maxPriority !== a.maxPriority) {
            return b.maxPriority - a.maxPriority;
        }
        return a.minId - b.minId;
    });

    const winner = plans[0];
    return {
        eligiblePromotions: publicEligible,
        appliedPromotions: winner.appliedPromotions,
        totalDiscountAmount: winner.totalDiscountAmount,
        totalGiftValue: winner.totalGiftValue,
        totalBenefitValue: winner.totalBenefitValue,
        giftItems: winner.giftItems,
    };
}
