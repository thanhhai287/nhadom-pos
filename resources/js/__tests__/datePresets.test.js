import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
    buildDatePresets,
    formatLocalDateYmd,
    initDatePresets,
    resolveActiveDatePresetKey,
} from '../admin/datePresets';

describe('U4 — Quick Date Range Presets Helper (datePresets.js)', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('computes accurate local YYYY-MM-DD ranges for Hôm nay, Hôm qua, 7 ngày qua, Tháng này, and Tháng trước', () => {
        // Local anchor: 2026-03-05 01:15:00 (early morning in UTC+7 where UTC is still 2026-03-04)
        const ref = new Date(2026, 2, 5, 1, 15, 0);
        expect(formatLocalDateYmd(ref)).toBe('2026-03-05');

        const presets = buildDatePresets(ref);
        expect(presets.map((p) => p.label)).toEqual([
            'Hôm nay',
            'Hôm qua',
            '7 ngày qua',
            'Tháng này',
            'Tháng trước',
        ]);

        const byKey = Object.fromEntries(presets.map((p) => [p.key, p]));
        expect(byKey.today).toMatchObject({ start: '2026-03-05', end: '2026-03-05' });
        expect(byKey.yesterday).toMatchObject({ start: '2026-03-04', end: '2026-03-04' });
        expect(byKey.last_7_days).toMatchObject({ start: '2026-02-27', end: '2026-03-05' });
        expect(byKey.this_month).toMatchObject({ start: '2026-03-01', end: '2026-03-31' });
        expect(byKey.last_month).toMatchObject({ start: '2026-02-01', end: '2026-02-28' });

        // Matches both endOfMonth (Reports default) and today (Cashbook default) for Tháng này
        expect(resolveActiveDatePresetKey(presets, '2026-03-01', '2026-03-31')).toBe('this_month');
        expect(resolveActiveDatePresetKey(presets, '2026-03-01', '2026-03-05')).toBe('this_month');
        expect(resolveActiveDatePresetKey(presets, '2026-03-05', '2026-03-05')).toBe('today');
        expect(resolveActiveDatePresetKey(presets, '2026-01-10', '2026-01-20')).toBe('');
    });

    it('attaches preset pills to date-range filter forms (start_date/end_date, from_date/to_date, [data-date-range-form]) and ignores single-date forms', () => {
        document.body.innerHTML = `
            <form id="sales-filter">
                <input type="date" name="start_date" value="2026-12-01">
                <input type="date" name="end_date" value="2026-12-31">
            </form>
            <form id="custom-range" data-date-range-form>
                <input type="date" name="d1" value="">
                <input type="date" name="d2" value="">
            </form>
            <form id="single-date-form">
                <input type="date" name="date" value="2026-12-15">
            </form>
        `;

        const fixedNow = () => new Date(2026, 11, 15, 10, 0, 0);
        const count = initDatePresets(document, { now: fixedNow });
        expect(count).toBe(2);

        // Idempotent on second call
        expect(initDatePresets(document, { now: fixedNow })).toBe(0);
        expect(document.querySelectorAll('#sales-filter [data-testid="nd-date-presets"]')).toHaveLength(1);
        expect(document.querySelector('#single-date-form [data-testid="nd-date-presets"]')).toBeNull();

        const salesForm = document.getElementById('sales-filter');
        const startInput = salesForm.querySelector('[name="start_date"]');
        const endInput = salesForm.querySelector('[name="end_date"]');

        // Initially matches Tháng này (2026-12-01 -> 2026-12-31)
        const thisMonthChip = salesForm.querySelector('[data-testid="date-preset-this_month"]');
        const todayChip = salesForm.querySelector('[data-testid="date-preset-today"]');
        const last7Chip = salesForm.querySelector('[data-testid="date-preset-last_7_days"]');
        expect(thisMonthChip.classList.contains('is-active')).toBe(true);
        expect(thisMonthChip.getAttribute('aria-pressed')).toBe('true');
        expect(todayChip.classList.contains('is-active')).toBe(false);

        const inputSpy = vi.fn();
        const changeSpy = vi.fn();
        startInput.addEventListener('input', inputSpy);
        endInput.addEventListener('change', changeSpy);

        // Clicking "7 ngày qua" fills 2026-12-09 .. 2026-12-15, fires events, and switches active highlight
        last7Chip.click();
        expect(startInput.value).toBe('2026-12-09');
        expect(endInput.value).toBe('2026-12-15');
        expect(inputSpy).toHaveBeenCalledTimes(1);
        expect(changeSpy).toHaveBeenCalledTimes(1);
        expect(last7Chip.classList.contains('is-active')).toBe(true);
        expect(thisMonthChip.classList.contains('is-active')).toBe(false);

        // Manual date edit to arbitrary custom range clears active preset highlight
        startInput.value = '2026-12-03';
        startInput.dispatchEvent(new Event('change', { bubbles: true }));
        expect(last7Chip.classList.contains('is-active')).toBe(false);

        // Manual date edit matching Hôm nay lights up Hôm nay chip
        startInput.value = '2026-12-15';
        endInput.value = '2026-12-15';
        endInput.dispatchEvent(new Event('change', { bubbles: true }));
        expect(todayChip.classList.contains('is-active')).toBe(true);
    });
});
