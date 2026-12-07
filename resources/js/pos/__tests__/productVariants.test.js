import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { normalizeCatalogProduct } from '../api';
import CartLine from '../components/CartLine.vue';
import VariantPickerModal from '../components/VariantPickerModal.vue';
import { useOrderTabs } from '../composables/useOrderTabs';
import {
    findCatalogMatchByExactCode,
    searchProducts,
} from '../composables/useProductSearch';

const poloProduct = normalizeCatalogProduct({
    id: 88,
    product_name: 'Áo thun Polo Cotton',
    product_code: 'POLO-01',
    product_barcode: null,
    barcode: 'POLO-01',
    category_id: 5,
    price: 195000,
    effective_price: 195000,
    quantity: 30,
    formatted_stock: '30 áo',
    unit: 'Áo',
    has_variants: true,
    units: [
        {
            id: 881,
            unit_name: 'Áo',
            ratio: 1,
            price: 195000,
            effective_price: 195000,
            barcode: null,
            is_base: true,
            is_default_sale: true,
        },
    ],
    variants: [
        {
            id: 901,
            sku: 'POLO-DO-M',
            barcode: '8939000901',
            variant_label: 'Đỏ / M',
            attributes: { 'Màu sắc': 'Đỏ', Size: 'M' },
            price: 195000,
            effective_price: 195000,
            cost: 110000,
            quantity: 10,
        },
        {
            id: 902,
            sku: 'POLO-DO-XL',
            barcode: '8939000902',
            variant_label: 'Đỏ / XL',
            attributes: { 'Màu sắc': 'Đỏ', Size: 'XL' },
            price: 210000,
            effective_price: 210000,
            cost: 115000,
            quantity: 8,
        },
        {
            id: 903,
            sku: 'POLO-XANH-XL',
            barcode: '8939000903',
            variant_label: 'Xanh / XL',
            attributes: { 'Màu sắc': 'Xanh', Size: 'XL' },
            price: 210000,
            effective_price: 210000,
            cost: 115000,
            quantity: 12,
        },
    ],
});

describe('T18 — POS Product Variants (Màu / Size)', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('matches variant barcode and SKU directly via scanner/search without requiring modal', () => {
        const catalog = [poloProduct];

        const byBarcode = findCatalogMatchByExactCode(catalog, '8939000902');
        expect(byBarcode).not.toBeNull();
        expect(byBarcode.product.id).toBe(88);
        expect(byBarcode.variant).not.toBeNull();
        expect(byBarcode.variant.id).toBe(902);
        expect(byBarcode.variant.variant_label).toBe('Đỏ / XL');

        const bySku = findCatalogMatchByExactCode(catalog, 'polo-xanh-xl');
        expect(bySku).not.toBeNull();
        expect(bySku.variant?.id).toBe(903);

        expect(searchProducts(catalog, '8939000903').map((p) => p.id)).toEqual([88]);
        expect(searchProducts(catalog, 'polo-do-m').map((p) => p.id)).toEqual([88]);
    });

    it('renders VariantPickerModal chips, filters by attributes, and emits selected variant', async () => {
        const wrapper = mount(VariantPickerModal, {
            props: {
                product: poloProduct,
            },
        });

        expect(wrapper.text()).toContain('Áo thun Polo Cotton');
        expect(wrapper.findAll('.pos-variant-chip')).toHaveLength(3);

        // Filter by Màu sắc = Xanh -> only Xanh / XL remains
        const filterButtons = wrapper.findAll('.pos-variant-filter-chip');
        const xanhBtn = filterButtons.find((b) => b.text() === 'Xanh');
        expect(xanhBtn).toBeDefined();
        await xanhBtn.trigger('click');

        const filteredChips = wrapper.findAll('.pos-variant-chip');
        expect(filteredChips).toHaveLength(1);
        expect(filteredChips[0].text()).toContain('Xanh / XL');
        expect(filteredChips[0].text()).toContain('210.000 ₫');

        await filteredChips[0].trigger('click');
        expect(wrapper.emitted('select')).toBeTruthy();
        expect(wrapper.emitted('select')[0][0].variant.id).toBe(903);
    });

    it('stores distinct cart lines per variant, displays variant_label on CartLine, and includes variant_id in checkout payload', () => {
        const tabsState = useOrderTabs();

        const varDoM = poloProduct.variants[0];
        const varDoXl = poloProduct.variants[1];

        tabsState.addProduct(poloProduct, 1, { variant: varDoM });
        tabsState.addProduct(poloProduct, 2, { variant: varDoXl });

        expect(tabsState.items.value).toHaveLength(2);
        expect(tabsState.items.value[0].variant_label).toBe('Đỏ / M');
        expect(tabsState.items.value[0].product_price).toBe(195000);
        expect(tabsState.items.value[1].variant_label).toBe('Đỏ / XL');
        expect(tabsState.items.value[1].product_price).toBe(210000);
        expect(tabsState.totalPrice.value).toBe(195000 + 2 * 210000);

        const lineWrapper = mount(CartLine, {
            props: {
                item: tabsState.items.value[1],
                selected: true,
            },
        });
        expect(lineWrapper.text()).toContain('Áo thun Polo Cotton');
        expect(lineWrapper.text()).toContain('Đỏ / XL');

        expect(tabsState.buildCheckoutItemsPayload()).toEqual([
            {
                product_id: 88,
                product_unit_id: 881,
                variant_id: 901,
                quantity: 1,
                note: null,
            },
            {
                product_id: 88,
                product_unit_id: 881,
                variant_id: 902,
                quantity: 2,
                note: null,
            },
        ]);
    });
});
