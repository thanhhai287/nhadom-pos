import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import CartLine from '../components/CartLine.vue';
import { computeVariantUnitPrice } from '../composables/useCart';
import { parsePercentInput } from '../composables/useMoney';
import {
    TABS_STORAGE_KEY,
    buildTabsStorageKey,
    useOrderTabs,
} from '../composables/useOrderTabs';

function memoryStorage() {
    const map = new Map();
    return {
        getItem: (k) => (map.has(k) ? map.get(k) : null),
        setItem: (k, v) => map.set(k, String(v)),
        removeItem: (k) => map.delete(k),
        key: (i) => Array.from(map.keys())[i] ?? null,
        get length() {
            return map.size;
        },
        dump: () => map,
    };
}

const baseProduct = {
    id: 10,
    product_name: 'Nước suối',
    product_code: 'NS',
    category_id: 1,
    product_price: 5000,
    units: [
        { id: 101, unit_name: 'Chai', ratio: 1, price: 5000, effective_price: 5000, is_default_sale: true },
        { id: 102, unit_name: 'Thùng', ratio: 24, price: 110000, effective_price: 110000 },
    ],
    variants: [],
    product_is_discount: 0,
    product_discount_percentage: 0,
    product_discount_amount: 0,
};

describe('Review fixes — cart pricing, per-user storage, vouchers', () => {
    beforeEach(() => {
        window.localStorage.clear();
        window.sessionStorage.clear();
    });

    it('variant × unit price matches PHP ProductVariant::getEffectivePrice (M2)', () => {
        const amountDiscount = { product_is_discount: 1, product_discount_percentage: 0, product_discount_amount: 5000 };
        const variant = { id: 1, price: 100000, effective_price: 95000 };
        // Fixed amount discount only applies to ratio 1 on the server
        expect(computeVariantUnitPrice(amountDiscount, variant, 1)).toBe(95000);
        expect(computeVariantUnitPrice(amountDiscount, variant, 6)).toBe(600000);

        // Percentage applies on the multiplied base, rounded once
        const pct = { product_is_discount: 1, product_discount_percentage: 15, product_discount_amount: 0 };
        expect(computeVariantUnitPrice(pct, { price: 33333 }, 3)).toBe(Math.round((33333 * 3 * 85) / 100));

        const tabs = useOrderTabs({ storage: memoryStorage(), userId: 1, windowId: 'w1' });
        const product = {
            ...baseProduct,
            ...amountDiscount,
            variants: [{ id: 501, variant_label: 'Đỏ', price: 100000, effective_price: 95000 }],
            units: [
                { id: 101, unit_name: 'Cái', ratio: 1, price: 100000, effective_price: 95000, is_default_sale: true },
                { id: 103, unit_name: 'Hộp 6', ratio: 6, price: 600000, effective_price: 600000 },
            ],
        };
        tabs.addProduct(product, 1, { variant: product.variants[0], unit: product.units[1] });
        expect(tabs.items.value[0].product_price).toBe(600000);

        tabs.changeItemUnit(tabs.items.value[0], 101);
        expect(tabs.items.value[0].product_price).toBe(95000);
    });

    it('non-stackable % voucher uses the items subtotal like the server, capped by payable (M1)', () => {
        const tabs = useOrderTabs({ storage: memoryStorage(), windowId: 'w1' });
        tabs.addProduct({ ...baseProduct, units: [], product_price: 100000 }, 2);
        tabs.setOrderDiscount({ type: 'amount', value: 50000 });
        tabs.setAppliedVoucher({
            code: 'GIAM10',
            discount_type: 'percent',
            discount_value: 10,
            is_stackable: false,
            min_order_amount: 0,
        });
        // server: 10% × 200.000 = 20.000 (not 10% × 150.000)
        expect(tabs.voucherDiscountAmount.value).toBe(20000);
        expect(tabs.totalPrice.value).toBe(200000 - 50000 - 20000);

        tabs.setAppliedVoucher({ code: 'GIAM10', discount_type: 'percent', discount_value: 10, is_stackable: true });
        expect(tabs.voucherDiscountAmount.value).toBe(15000);
    });

    it('applies a validated voucher to the tab it was requested from even after a tab switch (M8)', () => {
        const tabs = useOrderTabs({ storage: memoryStorage(), windowId: 'w1' });
        const firstTabId = tabs.activeTabId.value;
        tabs.addTab();
        const secondTabId = tabs.activeTabId.value;

        expect(tabs.setAppliedVoucher({ code: 'abc', discount_type: 'amount', discount_value: 1000 }, firstTabId)).toBe(true);
        expect(tabs.tabs.value.find((t) => t.id === firstTabId).appliedVoucher.code).toBe('ABC');
        expect(tabs.tabs.value.find((t) => t.id === secondTabId).appliedVoucher).toBeNull();
        expect(tabs.setAppliedVoucher({ code: 'X' }, 'missing-tab')).toBe(false);
    });

    it('stores tabs per user and drops unscoped legacy carts (finding 3)', () => {
        const storage = memoryStorage();
        storage.setItem(TABS_STORAGE_KEY, JSON.stringify({ tabs: [{ id: 't', number: 1, items: [{ id: 99, quantity: 1 }] }] }));

        const userA = useOrderTabs({ storage, userId: 7, windowId: 'w1' });
        expect(userA.items.value).toHaveLength(0);
        expect(storage.getItem(TABS_STORAGE_KEY)).toBeNull();

        userA.addProduct(baseProduct, 1);
        expect(userA.storageKey).toBe(buildTabsStorageKey(7));

        return Promise.resolve().then(() => {
            expect(JSON.parse(storage.getItem(buildTabsStorageKey(7))).tabs[0].items).toHaveLength(1);
            const userB = useOrderTabs({ storage, userId: 8, windowId: 'w1' });
            expect(userB.items.value).toHaveLength(0);
        });
    });

    it('never reuses a checkout client_uuid persisted by another POS window (M7)', async () => {
        const storage = memoryStorage();
        const windowA = useOrderTabs({ storage, userId: 1, windowId: 'window-A' });
        windowA.addProduct(baseProduct, 1);
        await Promise.resolve();
        const uuidA = windowA.ensureClientUuid();

        const reloadedA = useOrderTabs({ storage, userId: 1, windowId: 'window-A' });
        expect(reloadedA.items.value).toHaveLength(1);
        expect(reloadedA.ensureClientUuid()).toBe(uuidA);

        const windowB = useOrderTabs({ storage, userId: 1, windowId: 'window-B' });
        expect(windowB.items.value).toHaveLength(1);
        expect(windowB.ensureClientUuid()).not.toBe(uuidA);
    });

    it('re-prices persisted cart lines from a fresh catalog and reports the changes (finding 4)', () => {
        const tabs = useOrderTabs({ storage: memoryStorage(), windowId: 'w1' });
        tabs.addProduct(baseProduct, 2);
        tabs.addProduct(baseProduct, 1, { unit: baseProduct.units[1] });
        const uuidBefore = tabs.ensureClientUuid();

        const freshCatalog = [
            {
                ...baseProduct,
                product_price: 6000,
                units: [
                    { id: 101, unit_name: 'Chai', ratio: 1, price: 6000, effective_price: 6000, is_default_sale: true },
                    { id: 102, unit_name: 'Thùng', ratio: 24, price: 110000, effective_price: 110000 },
                ],
            },
        ];

        const changes = tabs.reconcileCartWithCatalog(freshCatalog, { priceLists: [] });
        expect(changes).toHaveLength(1);
        expect(changes[0]).toMatchObject({ product_name: 'Nước suối', old_price: 5000, new_price: 6000 });
        expect(tabs.items.value[0].product_price).toBe(6000);
        expect(tabs.items.value[1].product_price).toBe(110000);
        expect(tabs.totalPrice.value).toBe(2 * 6000 + 110000);
        expect(tabs.ensureClientUuid()).not.toBe(uuidBefore);

        expect(tabs.reconcileCartWithCatalog(freshCatalog, { priceLists: [] })).toEqual([]);
    });

    it('parses percentages typed with a comma or a dot (M10)', async () => {
        expect(parsePercentInput('12,5')).toBe(12.5);
        expect(parsePercentInput('12.5')).toBe(12.5);
        expect(parsePercentInput('7,25%')).toBe(7.25);
        expect(parsePercentInput('1.2.3')).toBe(1.23);
        expect(parsePercentInput('')).toBe(0);
        expect(parsePercentInput('150')).toBe(150); // not clamped: flagged invalid by the UI

        const wrapper = mount(CartLine, {
            props: {
                item: {
                    id: 1,
                    line_key: '1:u0:v0',
                    product_name: 'A',
                    product_price: 100000,
                    quantity: 1,
                    units: [],
                    isShowDiscount: true,
                    discount: { type: 'percent', value: 0 },
                },
                selected: true,
                canDiscount: true,
            },
        });
        const input = wrapper.find('.pos-cart-line__discount-input');
        expect(input.exists()).toBe(true);
        expect(input.attributes('inputmode')).toBe('decimal');
        await input.setValue('12,5');
        const emitted = wrapper.emitted('update-discount');
        expect(emitted[emitted.length - 1][0].discount).toEqual({ type: 'percent', value: 12.5 });
    });
});
