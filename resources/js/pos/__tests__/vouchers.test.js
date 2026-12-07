import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import CartPanel from '../components/CartPanel.vue';
import { useOrderTabs } from '../composables/useOrderTabs';

describe('T26 POS Voucher Input, Validation & Discount Calculation', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('calculates stackable and non-stackable voucher discounts and disables voucher when cart drops below min_order_amount', () => {
        const tabsState = useOrderTabs();
        const product = { id: 10, category_id: 1, product_name: 'Hộp quà Tết', product_price: 150000 };

        tabsState.setPromotions([
            {
                id: 1,
                name: 'Giảm 20k đơn từ 200k',
                type: 'order_discount',
                rules: { min_order_amount: 200000, discount_type: 'amount', discount_value: 20000 },
                is_stackable: true,
                auto_apply: true,
                is_active: true,
            },
        ]);

        tabsState.addProduct(product, 2); // 300,000 VND -> promo -20,000 = 280,000

        // Apply stackable 10% voucher (min_order 200,000): 10% of 280,000 = 28,000 -> total 252,000
        tabsState.setAppliedVoucher({
            voucher_id: 5,
            code: 'tet10',
            name: 'Voucher Tết 10%',
            discount_type: 'percent',
            discount_value: 10,
            max_discount_amount: 50000,
            min_order_amount: 200000,
            is_stackable: true,
        });

        expect(tabsState.appliedVoucher.value.code).toBe('TET10');
        expect(tabsState.promotionDiscountAmount.value).toBe(20000);
        expect(tabsState.voucherDiscountAmount.value).toBe(28000);
        expect(tabsState.totalPrice.value).toBe(252000);
        expect(tabsState.buildVoucherCodePayload()).toBe('TET10');

        // Decrease quantity to 1 (150,000 < 200,000 min_order_amount) -> voucher inactive & excluded from checkout payload!
        tabsState.setItemQuantity(10, 1);
        expect(tabsState.isVoucherBelowMinOrder.value).toBe(true);
        expect(tabsState.voucherDiscountAmount.value).toBe(0);
        expect(tabsState.buildVoucherCodePayload()).toBeNull();

        // Increase back to 2 and test non-stackable voucher (replaces 20k promotion)
        tabsState.setItemQuantity(10, 2);
        tabsState.setAppliedVoucher({
            voucher_id: 6,
            code: 'SOLO60K',
            name: 'Giảm độc lập 60k',
            discount_type: 'amount',
            discount_value: 60000,
            min_order_amount: 200000,
            is_stackable: false,
        });

        expect(tabsState.promotionDiscountAmount.value).toBe(0);
        expect(tabsState.voucherDiscountAmount.value).toBe(60000);
        expect(tabsState.totalPrice.value).toBe(240000);
    });

    it('emits apply-voucher on case-insensitive input and renders active voucher chip and errors in CartPanel', async () => {
        const wrapper = mount(CartPanel, {
            props: {
                items: [{ id: 10, product_name: 'Hộp quà Tết', product_price: 300000, quantity: 1 }],
                itemsSubtotal: 300000,
                totalQuantity: 1,
                totalPrice: 300000,
            },
        });

        const input = wrapper.find('#pos-voucher-code-input');
        expect(input.exists()).toBe(true);
        await input.setValue('  tet2026  ');
        await wrapper.find('.pos-cart-voucher__apply-btn').trigger('click');

        expect(wrapper.emitted('apply-voucher')).toBeTruthy();
        expect(wrapper.emitted('apply-voucher')[0][0]).toBe('tet2026');

        // Display validation error (e.g. expired code)
        await wrapper.setProps({
            voucherError: 'Mã giảm giá đã hết hạn sử dụng.',
        });
        expect(wrapper.find('.pos-cart-voucher__error').text()).toContain('Mã giảm giá đã hết hạn sử dụng.');

        // Display applied voucher chip & summary row
        await wrapper.setProps({
            voucherError: '',
            appliedVoucher: {
                voucher_id: 9,
                code: 'TET2026',
                name: 'Lì xì 50k',
                discount_type: 'amount',
                discount_value: 50000,
                min_order_amount: 200000,
                is_stackable: true,
            },
            voucherDiscountAmount: 50000,
            totalPrice: 250000,
        });

        expect(wrapper.find('.pos-cart-voucher__chip').text()).toContain('TET2026');
        expect(wrapper.text()).toContain('-50.000 ₫');

        await wrapper.find('.pos-cart-voucher__remove-btn').trigger('click');
        expect(wrapper.emitted('remove-voucher')).toBeTruthy();
    });
});
