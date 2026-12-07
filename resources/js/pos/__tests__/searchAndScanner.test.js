import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import ProductSearch from '../components/ProductSearch.vue';
import { createUsbScannerDetector } from '../composables/useBarcodeScanner';
import {
    findProductByExactCode,
    normalizeVietnamese,
    searchProducts,
} from '../composables/useProductSearch';

const sampleCatalog = [
    {
        id: 1,
        product_name: 'Bạc xỉu đá',
        product_code: 'BX-001',
        product_barcode: '8934567890001',
        barcode: '8934567890001',
        product_price: 29000,
        quantity: 20,
    },
    {
        id: 2,
        product_name: 'Sữa đặc Ông Thọ Đỏ',
        product_code: 'SD-OTD',
        product_barcode: '8934567890002',
        barcode: '8934567890002',
        product_price: 26000,
        quantity: 15,
    },
    {
        id: 3,
        product_name: 'Trà đào cam sả',
        product_code: 'TDCS-03',
        product_barcode: null,
        barcode: 'TDCS-03',
        product_price: 35000,
        quantity: 12,
    },
];

describe('Vietnamese accent normalization & catalog search', () => {
    it('strips Vietnamese diacritics via NFD and converts đ/Đ to d', () => {
        expect(normalizeVietnamese('Bạc xỉu đá')).toBe('bac xiu da');
        expect(normalizeVietnamese('Sữa đặc Ông Thọ Đỏ')).toBe('sua dac ong tho do');
        expect(normalizeVietnamese('  ĐƯỜNG   PHÈN  ')).toBe('duong phen');
        expect(normalizeVietnamese(null)).toBe('');
    });

    it('searches by unaccented name, product_code, and product_barcode with max 20 results', () => {
        expect(searchProducts(sampleCatalog, 'bac xiu').map((p) => p.id)).toEqual([1]);
        expect(searchProducts(sampleCatalog, 'ong tho do').map((p) => p.id)).toEqual([2]);
        expect(searchProducts(sampleCatalog, 'tdcs').map((p) => p.id)).toEqual([3]);
        expect(searchProducts(sampleCatalog, '8934567890002').map((p) => p.id)).toEqual([2]);

        const manyProducts = Array.from({ length: 35 }, (_, idx) => ({
            id: idx + 100,
            product_name: `Cà phê món số ${idx + 1}`,
            product_code: `CF-${idx + 1}`,
            product_barcode: null,
            barcode: `CF-${idx + 1}`,
            product_price: 20000,
            quantity: 10,
        }));

        const limited = searchProducts(manyProducts, 'ca phe');
        expect(limited).toHaveLength(20);
    });

    it('matches exact barcode or product_code case-insensitively', () => {
        expect(findProductByExactCode(sampleCatalog, '8934567890001')?.id).toBe(1);
        expect(findProductByExactCode(sampleCatalog, 'tdcs-03')?.id).toBe(3);
        expect(findProductByExactCode(sampleCatalog, '893456')).toBeNull();
        expect(findProductByExactCode(sampleCatalog, 'KHONG-TON-TAI')).toBeNull();
    });
});

describe('USB barcode scanner detector (< 50ms interval + Enter)', () => {
    it('recognizes bursts where consecutive keys arrive < 50ms apart and end with Enter', () => {
        const onScan = vi.fn();
        const detector = createUsbScannerDetector({ maxIntervalMs: 50, minLength: 3, onScan });

        const code = '8934567890001';
        let time = 1000;
        for (const char of code) {
            const step = detector.feedKey({ key: char, timeStamp: time });
            expect(step.scanned).toBe(false);
            time += 12; // 12ms < 50ms
        }

        const finalStep = detector.feedKey({ key: 'Enter', timeStamp: time });
        expect(finalStep).toEqual({ scanned: true, code: '8934567890001' });
        expect(onScan).toHaveBeenCalledTimes(1);
        expect(onScan).toHaveBeenCalledWith('8934567890001');
    });

    it('ignores normal human typing (>= 50ms between keystrokes) and handles Shift key cleanly', () => {
        const onScan = vi.fn();
        const detector = createUsbScannerDetector({ maxIntervalMs: 50, minLength: 3, onScan });

        // Slow typing (120ms apart) -> NOT treated as scanner
        detector.feedKey({ key: 'b', timeStamp: 100 });
        detector.feedKey({ key: 'a', timeStamp: 220 });
        detector.feedKey({ key: 'c', timeStamp: 340 });
        const humanEnter = detector.feedKey({ key: 'Enter', timeStamp: 460 });
        expect(humanEnter.scanned).toBe(false);
        expect(onScan).not.toHaveBeenCalled();

        // Rapid scan with Shift before uppercase letters
        detector.feedKey({ key: 'Shift', timeStamp: 1000 });
        detector.feedKey({ key: 'B', timeStamp: 1005 });
        detector.feedKey({ key: 'Shift', timeStamp: 1015 });
        detector.feedKey({ key: 'X', timeStamp: 1020 });
        detector.feedKey({ key: '-', timeStamp: 1032 });
        detector.feedKey({ key: '0', timeStamp: 1045 });
        detector.feedKey({ key: '1', timeStamp: 1058 });
        const scanEnter = detector.feedKey({ key: 'Enter', timeStamp: 1070 });
        expect(scanEnter).toEqual({ scanned: true, code: 'BX-01' });
        expect(onScan).toHaveBeenCalledWith('BX-01');
    });
});

describe('ProductSearch dropdown keyboard navigation', () => {
    it('navigates suggestions with ArrowDown/ArrowUp and selects with Enter', async () => {
        const wrapper = mount(ProductSearch, {
            props: {
                modelValue: '',
                products: sampleCatalog,
                autoFocus: false,
            },
        });

        const input = wrapper.find('input.pos-search-bar__input');
        await input.setValue('893456789');
        await wrapper.setProps({ modelValue: '893456789' });

        const options = wrapper.findAll('.pos-search-dropdown__item');
        expect(options).toHaveLength(2);
        expect(options[0].classes()).toContain('is-highlighted');

        await input.trigger('keydown', { key: 'ArrowDown' });
        expect(wrapper.findAll('.pos-search-dropdown__item')[1].classes()).toContain('is-highlighted');

        await input.trigger('keydown', { key: 'Enter' });
        expect(wrapper.emitted('select-product')).toBeTruthy();
        expect(wrapper.emitted('select-product')[0][0].id).toBe(2);
    });
});
