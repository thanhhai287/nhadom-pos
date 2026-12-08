import { computed, ref, unref } from 'vue';

const vndFormatter = new Intl.NumberFormat('vi-VN');

export function formatNumber(value) {
    const numeric = Math.round(Number(value) || 0);
    return vndFormatter.format(numeric);
}

export function formatPrice(value) {
    return `${formatNumber(value)} ₫`;
}

export function parseMoney(input) {
    if (typeof input === 'number') {
        if (!Number.isFinite(input) || input <= 0) {
            return 0;
        }
        return Math.round(input);
    }

    const digits = String(input ?? '').replace(/\D/g, '');
    if (digits === '') {
        return 0;
    }

    const parsed = Number.parseInt(digits, 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
}

/**
 * Parse a percentage typed by a Vietnamese cashier: both "12,5" and "12.5" mean 12.5.
 * Only the first decimal separator is honoured; the result is rounded to 2 decimals (same
 * precision as sanitizeDiscount). Values above 100 are NOT clamped so the UI can flag them
 * as invalid instead of silently granting a 100% discount.
 */
export function parsePercentInput(input) {
    if (typeof input === 'number') {
        if (!Number.isFinite(input) || input <= 0) {
            return 0;
        }
        return Math.round(input * 100) / 100;
    }

    const normalized = String(input ?? '')
        .replace(/,/g, '.')
        .replace(/[^0-9.]/g, '');
    if (normalized === '') {
        return 0;
    }

    const [intPart, ...rest] = normalized.split('.');
    const decimals = rest.join('');
    const parsed = Number.parseFloat(`${intPart || '0'}${rest.length > 0 ? `.${decimals}` : ''}`);
    if (!Number.isFinite(parsed) || parsed <= 0) {
        return 0;
    }

    return Math.round(parsed * 100) / 100;
}

export function buildQuickCashSuggestions(totalAmount) {
    const total = Math.max(0, Math.round(Number(totalAmount) || 0));
    const suggestions = [
        {
            label: 'Đủ tiền',
            amount: total,
            isExact: true,
        },
    ];

    if (total <= 0) {
        return suggestions;
    }

    const candidates = [
        Math.ceil(total / 1000) * 1000,
        Math.ceil(total / 10000) * 10000,
        Math.ceil(total / 50000) * 50000,
        Math.ceil(total / 100000) * 100000,
        Math.max(200000, Math.ceil(total / 200000) * 200000),
        Math.max(500000, Math.ceil(total / 500000) * 500000),
    ];

    const seen = new Set([total]);
    const uniqueAmounts = [];

    for (const candidate of candidates) {
        if (candidate > total && !seen.has(candidate)) {
            seen.add(candidate);
            uniqueAmounts.push(candidate);
        }
    }

    uniqueAmounts.sort((a, b) => a - b);

    for (const amount of uniqueAmounts.slice(0, 5)) {
        suggestions.push({
            label: formatPrice(amount),
            amount,
            isExact: false,
        });
    }

    return suggestions;
}

export function useMoney(totalPriceSource = 0) {
    const paid = ref(0);

    const totalAmount = computed(() => Math.max(0, Math.round(Number(unref(totalPriceSource)) || 0)));

    const formattedPaid = computed({
        get() {
            return formatNumber(paid.value);
        },
        set(value) {
            paid.value = parseMoney(value);
        },
    });

    const changeAmount = computed(() => Math.max(0, paid.value - totalAmount.value));
    const shortfallAmount = computed(() => Math.max(0, totalAmount.value - paid.value));
    const isEnoughPaid = computed(() => paid.value >= totalAmount.value);

    const quickCashSuggestions = computed(() => buildQuickCashSuggestions(totalAmount.value));

    function setPaid(amount) {
        paid.value = parseMoney(amount);
    }

    function syncPaidToTotal() {
        paid.value = totalAmount.value;
    }

    function resetPaid() {
        paid.value = 0;
    }

    return {
        paid,
        formattedPaid,
        changeAmount,
        shortfallAmount,
        isEnoughPaid,
        quickCashSuggestions,
        setPaid,
        syncPaidToTotal,
        resetPaid,
        formatNumber,
        formatPrice,
        parseMoney,
        parsePercentInput,
    };
}
