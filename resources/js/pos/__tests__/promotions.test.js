import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import CartPanel from '../components/CartPanel.vue';
import { useOrderTabs } from '../composables/useOrderTabs';

describe('T25 POS Promotions & Free Gifts UI', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('auto-applies optimal promotions, computes discounts, and exposes buy_x_get_y free gift lines', () => {
        const tabsState = useOrderTabs();
        const products = [
            { id: 10, category_id: 3, product_name: 'Cà phê Arabica', product_price: 100000 },
            { id: 99, category_id: 4, product_name: 'Phin nhôm cao cấp', product_price: 45000, unit: 'Cái' },
        ];
        tabsState.setCatalogProductsForPromotions(products);
        tabsState.setPromotions([
            {
                id: 1,
                name: 'Giảm 15% Cà phê',
                type: 'product_discount',
                rules: { product_ids: [10], discount_type: 'percent', discount_value: 15 },
                is_stackable: true,
                auto_apply: true,
                priority: 10,
                is_active: true,
            },
            {
                id: 2,
                name: 'Mua 2 Cà phê tặng 1 Phin nhôm',
                type: 'buy_x_get_y',
                rules: { buy_product_ids: [10], buy_quantity: 2, gift_product_id: 99, gift_quantity: 1 },
                is_stackable: true,
                auto_apply: true,
                priority: 5,
                is_active: true,
            },
        ]);

        tabsState.addProduct(products[0], 2); // 200,000 VND

        expect(tabsState.eligiblePromotions.value).toHaveLength(2);
        expect(tabsState.appliedPromotions.value).toHaveLength(2);
        expect(tabsState.promotionDiscountAmount.value).toBe(30000);
        expect(tabsState.totalPrice.value).toBe(170000);
        expect(tabsState.promotionGiftItems.value).toHaveLength(1);
        expect(tabsState.promotionGiftItems.value[0].product_name).toBe('Phin nhôm cao cấp');
        expect(tabsState.promotionGiftItems.value[0].quantity).toBe(1);
    });

    it('renders 🎁 promotions list, 0 ₫ gift lines, and promotion discount in CartPanel', async () => {
        const wrapper = mount(CartPanel, {
            props: {
                items: [{ id: 10, product_name: 'Cà phê Arabica', product_price: 100000, quantity: 2 }],
                itemsSubtotal: 200000,
                eligiblePromotions: [
                    { id: 1, name: 'Giảm 15% Cà phê', type: 'product_discount', discount_amount: 30000 },
                    { id: 2, name: 'Mua 2 tặng 1 Phin', type: 'buy_x_get_y', discount_amount: 0 },
                ],
                appliedPromotions: [
                    { id: 1, name: 'Giảm 15% Cà phê', type: 'product_discount', discount_amount: 30000 },
                    { id: 2, name: 'Mua 2 tặng 1 Phin', type: 'buy_x_get_y', discount_amount: 0 },
                ],
                promotionDiscountAmount: 30000,
                giftItems: [
                    {
                        promotion_id: 2,
                        promotion_name: 'Mua 2 tặng 1 Phin',
                        product_id: 99,
                        product_name: 'Phin nhôm cao cấp',
                        unit_name: 'Cái',
                        quantity: 1,
                        market_unit_price: 45000,
                    },
                ],
                totalQuantity: 2,
                totalPrice: 170000,
            },
        });

        expect(wrapper.text()).toContain('🎁');
        expect(wrapper.text()).toContain('Phin nhôm cao cấp');
        expect(wrapper.text()).toContain('0 ₫');
        expect(wrapper.text()).toContain('-30.000 ₫');

        await wrapper.find('.pos-cart-promotions__item').trigger('click');
        expect(wrapper.emitted('toggle-promotion')).toBeTruthy();
        expect(wrapper.emitted('toggle-promotion')[0][0]).toBe(1);
    });
});
