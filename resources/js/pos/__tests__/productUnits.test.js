import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { normalizeCatalogProduct } from '../api';
import CartLine from '../components/CartLine.vue';
import { useOrderTabs } from '../composables/useOrderTabs';
import {
    findCatalogMatchByExactCode,
    searchProducts,
} from '../composables/useProductSearch';

const beerCatalogProduct = normalizeCatalogProduct({
    id: 50,
    product_name: 'Bia Sài Gòn Lager',
    product_code: 'BIA-SG',
    product_barcode: '8930000000001',
    barcode: '8930000000001',
    category_id: 2,
    price: 12000,
    effective_price: 12000,
    quantity: 71,
    formatted_stock: '2 thùng 3 lốc 5 lon',
    unit: 'Lon',
    units: [
        {
            id: 501,
            unit_name: 'Lon',
            ratio: 1,
            price: 12000,
            effective_price: 12000,
            barcode: '8930000000001',
            is_base: true,
            is_default_sale: true,
        },
        {
            id: 502,
            unit_name: 'Lốc',
            ratio: 6,
            price: 70000,
            effective_price: 70000,
            barcode: '8930000000006',
            is_base: false,
            is_default_sale: false,
        },
        {
            id: 503,
            unit_name: 'Thùng',
            ratio: 24,
            price: 265000,
            effective_price: 265000,
            barcode: '8930000000024',
            is_base: false,
            is_default_sale: false,
        },
    ],
});

describe('T17 — POS Conversion Units (Lon / Lốc / Thùng)', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('matches carton barcode scan directly to the exact product and carton unit', () => {
        const catalog = [beerCatalogProduct];

        const cartonMatch = findCatalogMatchByExactCode(catalog, '8930000000024');
        expect(cartonMatch).not.toBeNull();
        expect(cartonMatch.product.id).toBe(50);
        expect(cartonMatch.unit).not.toBeNull();
        expect(cartonMatch.unit.id).toBe(503);
        expect(cartonMatch.unit.unit_name).toBe('Thùng');
        expect(cartonMatch.unit.ratio).toBe(24);
        expect(cartonMatch.unit.effective_price).toBe(265000);

        // Search box also finds product when typing unit barcode
        const searchHits = searchProducts(catalog, '8930000000024');
        expect(searchHits).toHaveLength(1);
        expect(searchHits[0].id).toBe(50);
    });

    it('supports multiple lines of the same product with different units and switches unit prices cleanly', () => {
        const tabsState = useOrderTabs();

        // Add default unit (2 Lon)
        tabsState.addProduct(beerCatalogProduct, 2);
        // Scan carton unit (1 Thùng) -> separate lineKey in the same cart!
        const thungUnit = beerCatalogProduct.units.find((u) => u.id === 503);
        tabsState.addProduct(beerCatalogProduct, 1, { unit: thungUnit });

        expect(tabsState.items.value).toHaveLength(2);
        expect(tabsState.items.value[0].unit_name).toBe('Lon');
        expect(tabsState.items.value[0].product_price).toBe(12000);
        expect(tabsState.items.value[1].unit_name).toBe('Thùng');
        expect(tabsState.items.value[1].product_price).toBe(265000);
        expect(tabsState.totalPrice.value).toBe(2 * 12000 + 265000);

        // Change first line from Lon (501) -> Lốc (502)
        tabsState.changeItemUnit(tabsState.items.value[0], 502);
        expect(tabsState.items.value).toHaveLength(2);
        expect(tabsState.items.value[0].unit_name).toBe('Lốc');
        expect(tabsState.items.value[0].unit_ratio).toBe(6);
        expect(tabsState.items.value[0].product_price).toBe(70000);
        expect(tabsState.totalPrice.value).toBe(2 * 70000 + 265000);

        // Payload includes product_unit_id for each line
        expect(tabsState.buildCheckoutItemsPayload()).toEqual([
            {
                product_id: 50,
                product_unit_id: 502,
                quantity: 2,
                note: null,
            },
            {
                product_id: 50,
                product_unit_id: 503,
                quantity: 1,
                note: null,
            },
        ]);

        // Switching Lốc line (qty 2) to Thùng (503) merges into existing Thùng line (1 + 2 = 3 Thùng)
        tabsState.changeItemUnit(tabsState.items.value[0], 503);
        expect(tabsState.items.value).toHaveLength(1);
        expect(tabsState.items.value[0].unit_name).toBe('Thùng');
        expect(tabsState.items.value[0].quantity).toBe(3);
    });

    it('renders unit selector dropdown on CartLine and emits change-unit', async () => {
        const tabsState = useOrderTabs();
        const added = tabsState.addProduct(beerCatalogProduct, 1);

        const wrapper = mount(CartLine, {
            props: {
                item: added,
                selected: true,
                canDiscount: false,
            },
        });

        const select = wrapper.find('select.pos-cart-line__unit-select');
        expect(select.exists()).toBe(true);
        expect(select.text()).toContain('Lon');
        expect(select.text()).toContain('Lốc (x6)');
        expect(select.text()).toContain('Thùng (x24)');

        await select.setValue('503');
        expect(wrapper.emitted('change-unit')).toBeTruthy();
        expect(wrapper.emitted('change-unit')[0][0]).toEqual({
            item: added,
            unitId: 503,
        });
    });
});
