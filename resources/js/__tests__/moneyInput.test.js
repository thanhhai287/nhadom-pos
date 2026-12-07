import { describe, expect, it } from 'vitest';
import {
    formatMoneyInputElement,
    formatVndInputDigits,
    initMoneyInputs,
    setMoneyInputValue,
    stripVndInputDigits,
    unmaskFormMoneyInputs,
} from '../admin/moneyInput.js';

describe('Vietnamese VND Smart Money Input [data-money-input] (T34)', () => {
    it('formats integer VND with dot thousand separators and strips non-digits cleanly', () => {
        expect(formatVndInputDigits('1250000')).toBe('1.250.000');
        expect(formatVndInputDigits('25000.00')).toBe('25.000');
        expect(formatVndInputDigits('0')).toBe('0');
        expect(formatVndInputDigits('')).toBe('');
        expect(stripVndInputDigits('1.250.000 ₫')).toBe('1250000');
        expect(stripVndInputDigits('-45.000', true)).toBe('-45000');
    });

    it('formats live input typing and unmasks back to raw integer digits on form submit', () => {
        document.body.innerHTML = `
            <form id="test-money-form">
                <input id="cost" name="product_cost" type="text" data-money-input value="18000" />
                <input id="price" name="product_price" type="text" data-money-input value="" />
            </form>
        `;

        const form = document.getElementById('test-money-form');
        const costInput = document.getElementById('cost');
        const priceInput = document.getElementById('price');

        initMoneyInputs(document);
        expect(costInput.value).toBe('18.000');
        expect(costInput.getAttribute('inputmode')).toBe('numeric');

        priceInput.value = '350000';
        formatMoneyInputElement(priceInput);
        expect(priceInput.value).toBe('350.000');

        setMoneyInputValue(costInput, 245000);
        expect(costInput.value).toBe('245.000');

        unmaskFormMoneyInputs(form);
        expect(costInput.value).toBe('245000');
        expect(priceInput.value).toBe('350000');
    });
});
