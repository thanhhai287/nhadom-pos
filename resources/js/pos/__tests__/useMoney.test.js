import { describe, expect, it } from 'vitest';
import { ref } from 'vue';
import {
    buildQuickCashSuggestions,
    formatNumber,
    formatPrice,
    parseMoney,
    useMoney,
} from '../composables/useMoney';

describe('useMoney', () => {
    it('formats VND amounts without decimals and appends currency symbol', () => {
        expect(formatNumber(0)).toBe('0');
        expect(formatPrice(0)).toBe('0 ₫');
        expect(formatPrice(25000)).toBe('25.000 ₫');
        expect(formatPrice(1234000)).toBe('1.234.000 ₫');
        expect(formatPrice(50000000)).toBe('50.000.000 ₫');
    });

    it('parses formatted strings, raw digits, and edge inputs safely', () => {
        expect(parseMoney('1.000.000')).toBe(1000000);
        expect(parseMoney('25,500 ₫')).toBe(25500);
        expect(parseMoney('  85 000  ')).toBe(85000);
        expect(parseMoney('')).toBe(0);
        expect(parseMoney(null)).toBe(0);
        expect(parseMoney(undefined)).toBe(0);
        expect(parseMoney(-5000)).toBe(0);
        expect(parseMoney(40000000)).toBe(40000000);
    });

    it('generates at most 6 smart quick cash buttons starting with exact amount', () => {
        expect(buildQuickCashSuggestions(0)).toEqual([
            { label: 'Đủ tiền', amount: 0, isExact: true },
        ]);

        const for85k = buildQuickCashSuggestions(85000);
        expect(for85k[0]).toEqual({ label: 'Đủ tiền', amount: 85000, isExact: true });
        expect(for85k.length).toBeLessThanOrEqual(6);

        const amounts = for85k.map((entry) => entry.amount);
        expect(new Set(amounts).size).toBe(amounts.length);
        expect(amounts.slice(1)).toEqual([...amounts.slice(1)].sort((a, b) => a - b));
        expect(amounts).toContain(90000);
        expect(amounts).toContain(100000);
        expect(amounts).toContain(200000);
        expect(amounts).toContain(500000);
    });

    it('tracks reactive paid, change, shortfall, and formattedPaid setter/getter', () => {
        const total = ref(85000);
        const money = useMoney(total);

        money.syncPaidToTotal();
        expect(money.paid.value).toBe(85000);
        expect(money.isEnoughPaid.value).toBe(true);
        expect(money.changeAmount.value).toBe(0);
        expect(money.shortfallAmount.value).toBe(0);

        money.formattedPaid.value = '1.000.000';
        expect(money.paid.value).toBe(1000000);
        expect(money.formattedPaid.value).toBe('1.000.000');
        expect(money.changeAmount.value).toBe(915000);

        money.setPaid(50000);
        expect(money.isEnoughPaid.value).toBe(false);
        expect(money.shortfallAmount.value).toBe(35000);
        expect(money.changeAmount.value).toBe(0);

        money.resetPaid();
        expect(money.paid.value).toBe(0);
    });
});
