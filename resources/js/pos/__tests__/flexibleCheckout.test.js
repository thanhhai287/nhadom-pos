import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import CartPanel from '../components/CartPanel.vue';
import CheckoutModal from '../components/CheckoutModal.vue';
import { useOrderTabs } from '../composables/useOrderTabs';

describe('T12 flexible checkout: discounts, multi-payments, and credit', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('calculates line discount, order discount, quantity edits, and checkout payloads in useOrderTabs', () => {
        const tabsState = useOrderTabs();
        tabsState.addProduct({ id: 10, product_name: 'Trà ô long', product_price: 40000 }, 1);
        tabsState.setItemQuantity(10, 3); // 120,000
        tabsState.updateItemDiscount(10, { type: 'percent', value: 10 }); // -12,000 => 108,000
        tabsState.setOrderDiscount({ type: 'amount', value: 8000 }); // -8,000 => 100,000

        expect(tabsState.totalQuantity.value).toBe(3);
        expect(tabsState.itemsSubtotal.value).toBe(108000);
        expect(tabsState.orderDiscountAmount.value).toBe(8000);
        expect(tabsState.totalPrice.value).toBe(100000);

        const itemsPayload = tabsState.buildCheckoutItemsPayload(true);
        expect(itemsPayload).toEqual([
            {
                product_id: 10,
                quantity: 3,
                note: null,
                discount: { type: 'percent', value: 10 },
            },
        ]);
        expect(tabsState.buildOrderDiscountPayload(true)).toEqual({
            type: 'amount',
            value: 8000,
        });

        // When user lacks pos_discount permission (includeDiscounts = false), omit discounts
        expect(tabsState.buildCheckoutItemsPayload(false)[0].discount).toBeUndefined();
        expect(tabsState.buildOrderDiscountPayload(false)).toBeNull();
    });

    it('hides discount UI when canDiscount is false and displays it when canDiscount is true', async () => {
        const items = [
            {
                id: 1,
                product_name: 'Bánh phô mai',
                product_price: 50000,
                quantity: 2,
                isShowNote: false,
                note: '',
                isShowDiscount: true,
                discount: { type: 'amount', value: 0 },
            },
        ];

        const hiddenWrapper = mount(CartPanel, {
            props: {
                items,
                totalQuantity: 2,
                totalPrice: 100000,
                canDiscount: false,
            },
        });

        expect(hiddenWrapper.find('#pos-order-discount-input').exists()).toBe(false);
        expect(hiddenWrapper.find('.pos-cart-line__discount-btn').exists()).toBe(false);

        const allowedWrapper = mount(CartPanel, {
            props: {
                items,
                totalQuantity: 2,
                totalPrice: 100000,
                canDiscount: true,
            },
        });

        expect(allowedWrapper.find('#pos-order-discount-input').exists()).toBe(true);
        expect(allowedWrapper.find('.pos-cart-line__discount-btn').exists()).toBe(true);
    });

    it('computes cash-only change, blocks non-cash overflow, and gates credit checkbox by permission and customer', async () => {
        const wrapper = mount(CheckoutModal, {
            props: {
                open: true,
                customer: { id: 1, customer_name: 'Khách lẻ' },
                items: [{ id: 1, product_name: 'Cà phê', product_price: 100000, quantity: 1 }],
                totalQuantity: 1,
                totalPrice: 100000,
                payments: [
                    { id: 1, method: 'bank_transfer', amount: 40000 },
                    { id: 2, method: 'cash', amount: 80000 },
                ],
                canSellOnCredit: true,
                sellOnCredit: false,
            },
        });

        // Remaining after bank_transfer (40k) is 60k; cash 80k -> change = 20.000 ₫
        expect(wrapper.text()).toContain('Tiền thừa');
        expect(wrapper.text()).toContain('20.000 ₫');
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeUndefined();

        // Non-cash overflow (bank_transfer 110k > 100k) -> blocked
        await wrapper.setProps({
            payments: [{ id: 1, method: 'bank_transfer', amount: 110000 }],
        });
        expect(wrapper.text()).toContain('không được vượt quá tổng tiền phải trả');
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeDefined();

        // Shortfall (cash 30k < 100k) with Walk-in customer -> credit checkbox NOT shown, submit disabled
        await wrapper.setProps({
            payments: [{ id: 1, method: 'cash', amount: 30000 }],
        });
        expect(wrapper.text()).toContain('Còn thiếu');
        expect(wrapper.text()).toContain('70.000 ₫');
        expect(wrapper.find('.pos-credit-option__checkbox').exists()).toBe(false);
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeDefined();

        // Real customer (id = 5) WITHOUT canSellOnCredit -> checkbox still hidden
        await wrapper.setProps({
            customer: { id: 5, customer_name: 'Lê Minh Tuấn' },
            canSellOnCredit: false,
        });
        expect(wrapper.find('.pos-credit-option__checkbox').exists()).toBe(false);

        // Real customer WITH canSellOnCredit -> checkbox shown; checking it enables submit
        await wrapper.setProps({
            canSellOnCredit: true,
            sellOnCredit: true,
        });
        expect(wrapper.find('.pos-credit-option__checkbox').exists()).toBe(true);
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeUndefined();
    });
});
