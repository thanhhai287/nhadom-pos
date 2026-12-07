import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import CartPanel from '../components/CartPanel.vue';
import CheckoutModal from '../components/CheckoutModal.vue';
import CustomerPicker from '../components/CustomerPicker.vue';
import { useOrderTabs } from '../composables/useOrderTabs';

describe('T24 Customer Groups & Loyalty Points on POS', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('applies customer group default discount automatically unless manual order discount is higher', () => {
        const tabsState = useOrderTabs();
        tabsState.addProduct({ id: 10, product_name: 'Hạt mắc ca', product_price: 200000 }, 1);

        tabsState.setCustomer({
            id: 15,
            customer_name: 'Chị Lan VIP',
            customer_phone: '0909111222',
            customer_group_id: 2,
            customer_group_name: 'Hạng Vàng',
            customer_group_discount_percent: 10,
            points: 45,
        });

        expect(tabsState.groupDiscountPercent.value).toBe(10);
        expect(tabsState.isGroupDiscountApplied.value).toBe(true);
        expect(tabsState.orderDiscountAmount.value).toBe(20000);
        expect(tabsState.totalPrice.value).toBe(180000);

        // Higher manual discount (15% = 30,000) overrides 10% group discount
        tabsState.setOrderDiscount({ type: 'percent', value: 15 });
        expect(tabsState.isGroupDiscountApplied.value).toBe(false);
        expect(tabsState.orderDiscountAmount.value).toBe(30000);
        expect(tabsState.totalPrice.value).toBe(170000);
    });

    it('displays customer group and loyalty points in CustomerPicker and CartPanel', () => {
        const picker = mount(CustomerPicker, {
            props: {
                customer: {
                    id: 15,
                    customer_name: 'Chị Lan VIP',
                    customer_phone: '0909111222',
                    customer_group_name: 'Hạng Vàng',
                    customer_group_discount_percent: 10,
                    points: 45,
                },
            },
        });

        expect(picker.text()).toContain('Hạng Vàng');
        expect(picker.text()).toContain('-10%');
        expect(picker.text()).toContain('45 điểm');

        const panel = mount(CartPanel, {
            props: {
                items: [{ id: 10, product_name: 'Hạt mắc ca', product_price: 200000, quantity: 1 }],
                itemsSubtotal: 200000,
                orderDiscountAmount: 20000,
                groupDiscountPercent: 10,
                isGroupDiscountApplied: true,
                totalQuantity: 1,
                totalPrice: 180000,
                canDiscount: false, // Even cashier without pos_discount sees group discount summary!
            },
        });

        expect(panel.text()).toContain('CK nhóm khách (10%)');
        expect(panel.text()).toContain('20.000 ₫');
    });

    it('allows redeeming loyalty points in CheckoutModal, caps overflow, and computes earned points excluding redeemed portion', async () => {
        const wrapper = mount(CheckoutModal, {
            props: {
                open: true,
                customer: {
                    id: 15,
                    customer_name: 'Chị Lan VIP',
                    customer_phone: '0909111222',
                    points: 30, // max 30,000 VND
                },
                items: [{ id: 10, product_name: 'Cà phê đặc sản', product_price: 105000, quantity: 1 }],
                totalQuantity: 1,
                totalPrice: 105000,
                payments: [
                    { id: 1, method: 'points', amount: 20000 },
                    { id: 2, method: 'cash', amount: 85000 },
                ],
                loyaltyConfig: {
                    enabled: true,
                    earn_amount: 10000,
                    point_value: 1000,
                    allow_on_discounted_orders: false,
                },
            },
        });

        expect(wrapper.text()).toContain('30 điểm');
        // Earn base = 105,000 - 20,000 = 85,000 -> +8 điểm
        expect(wrapper.text()).toContain('+8 điểm');
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeUndefined();

        // Exceeding customer points (40,000 > 30,000) blocks submit
        await wrapper.setProps({
            payments: [
                { id: 1, method: 'points', amount: 40000 },
                { id: 2, method: 'cash', amount: 65000 },
            ],
        });

        expect(wrapper.find('.pos-loyalty-error').exists()).toBe(true);
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeDefined();
    });
});
