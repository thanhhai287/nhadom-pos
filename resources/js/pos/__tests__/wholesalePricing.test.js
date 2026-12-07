import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CartLine from '../components/CartLine.vue';
import { useOrderTabs } from '../composables/useOrderTabs';

function createMemoryStorage() {
    const store = new Map();
    return {
        getItem: (k) => (store.has(k) ? store.get(k) : null),
        setItem: (k, v) => store.set(k, String(v)),
        removeItem: (k) => store.delete(k),
    };
}

describe('POS Wholesale Pricing (Giá sỉ)', () => {
    const sampleProduct = {
        id: 101,
        product_name: 'Cà phê hạt Arabica 500g',
        product_code: 'ARABICA-500',
        product_price: 150000,
        unit: 'Gói',
        units: [
            {
                id: 1,
                unit_name: 'Gói',
                ratio: 1,
                price: 150000,
                effective_price: 150000,
                is_base: true,
                is_default_sale: true,
            },
        ],
    };

    const activeDealerList = {
        id: 10,
        name: 'Bảng giá sỉ Đại lý',
        customer_group_id: 5,
        priority: 10,
        is_active: true,
        starts_at: new Date(Date.now() - 86400_000).toISOString(),
        ends_at: new Date(Date.now() + 86400_000).toISOString(),
        items: [
            { id: 1, product_id: 101, product_unit_id: null, variant_id: null, min_quantity: 1, price: 125000 },
            { id: 2, product_id: 101, product_unit_id: null, variant_id: null, min_quantity: 5, price: 110000 },
        ],
    };

    const expiredDealerList = {
        id: 11,
        name: 'Bảng giá hết hạn',
        customer_group_id: 5,
        priority: 99,
        is_active: true,
        starts_at: new Date(Date.now() - 10 * 86400_000).toISOString(),
        ends_at: new Date(Date.now() - 2 * 86400_000).toISOString(),
        items: [
            { id: 3, product_id: 101, product_unit_id: null, variant_id: null, min_quantity: 1, price: 90000 },
        ],
    };

    it('applies wholesale price tiers for matching customer group, ignores expired lists, and reverts for walk-in', () => {
        const tabsState = useOrderTabs({
            storage: createMemoryStorage(),
            autoRestore: false,
        });

        tabsState.setPriceLists([activeDealerList, expiredDealerList]);

        // 1. Add product as Walk-in customer (id = 1) -> retail price 150,000, is_wholesale = false
        tabsState.addProduct(sampleProduct, 2);
        expect(tabsState.items.value[0].product_price).toBe(150000);
        expect(tabsState.items.value[0].is_wholesale).toBe(false);
        expect(tabsState.totalPrice.value).toBe(300000);

        // 2. Select customer in different group (group 99) -> still retail price
        tabsState.setCustomer({
            id: 22,
            customer_name: 'Khách nhóm khác',
            customer_phone: '0901111222',
            customer_group_id: 99,
        });
        expect(tabsState.items.value[0].product_price).toBe(150000);
        expect(tabsState.items.value[0].is_wholesale).toBe(false);

        // 3. Select customer in group 5 (Đại lý) -> immediately switches to tier 1 wholesale 125,000 (ignores expired 90,000!)
        tabsState.setCustomer({
            id: 33,
            customer_name: 'Đại lý Hoàng Gia',
            customer_phone: '0909888777',
            customer_group_id: 5,
        });
        expect(tabsState.items.value[0].is_wholesale).toBe(true);
        expect(tabsState.items.value[0].product_price).toBe(125000);
        expect(tabsState.items.value[0].retail_price).toBe(150000);
        expect(tabsState.items.value[0].price_list_name).toBe('Bảng giá sỉ Đại lý');
        expect(tabsState.totalPrice.value).toBe(250000);

        // 4. Increase quantity to 5 -> automatically jumps to tier 2 wholesale 110,000
        tabsState.setItemQuantity(tabsState.items.value[0], 5);
        expect(tabsState.items.value[0].product_price).toBe(110000);
        expect(tabsState.totalPrice.value).toBe(550000);

        // 5. Reset back to Walk-in customer -> restores retail price 150,000 and clears wholesale flag
        tabsState.resetCustomerToWalkIn();
        expect(tabsState.items.value[0].is_wholesale).toBe(false);
        expect(tabsState.items.value[0].product_price).toBe(150000);
        expect(tabsState.totalPrice.value).toBe(750000);
    });

    it('renders "Giá sỉ" badge and crossed-out retail price on CartLine when wholesale is active', () => {
        const wrapper = mount(CartLine, {
            props: {
                item: {
                    id: 101,
                    line_key: '101:u1:v0',
                    product_name: 'Cà phê hạt Arabica 500g',
                    quantity: 5,
                    product_price: 110000,
                    retail_price: 150000,
                    is_wholesale: true,
                    price_list_name: 'Bảng giá sỉ Đại lý',
                    unit_name: 'Gói',
                    units: [],
                    discount: { type: 'amount', value: 0 },
                },
                selected: true,
                canDiscount: false,
            },
        });

        const badge = wrapper.find('.pos-cart-line__wholesale-badge');
        expect(badge.exists()).toBe(true);
        expect(badge.text()).toBe('Giá sỉ');
        expect(wrapper.find('.pos-cart-line__retail-old').exists()).toBe(true);
        expect(wrapper.text()).toContain('150.000');
        expect(wrapper.text()).toContain('110.000');
    });
});
