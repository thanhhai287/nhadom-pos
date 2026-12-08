import 'fake-indexeddb/auto';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const api = vi.hoisted(() => ({
    fetchPosProducts: vi.fn(),
    submitPosCheckout: vi.fn(),
}));

vi.mock('../api', async (importOriginal) => {
    const actual = await importOriginal();
    return {
        ...actual,
        fetchPosProducts: api.fetchPosProducts,
        fetchPosCategories: vi.fn(async () => []),
        fetchPosPriceLists: vi.fn(async () => []),
        fetchPosPromotions: vi.fn(async () => []),
        submitPosCheckout: api.submitPosCheckout,
        fetchCurrentCashShift: vi.fn(async () => ({})),
    };
});

vi.mock('html2canvas', () => ({ default: vi.fn() }));

import PosApp from '../PosApp.vue';
import CheckoutModal from '../components/CheckoutModal.vue';
import ProductGrid from '../components/ProductGrid.vue';
import CartPanel from '../components/CartPanel.vue';
import { resetPosIndexedDb } from '../offline/posDb';

function product(price) {
    return {
        id: 1,
        product_name: 'Cà phê sữa',
        product_code: 'CF',
        barcode: 'CF',
        category_id: 0,
        product_price_old: price,
        product_price: price,
        quantity: 50,
        units: [],
        variants: [],
        product_is_discount: 0,
        product_discount_percentage: 0,
        product_discount_amount: 0,
    };
}

async function waitForCatalogLoads(count) {
    await vi.waitFor(() => expect(api.fetchPosProducts).toHaveBeenCalledTimes(count));
    await flushPromises();
}

describe('Review fixes — PosApp online checkout price reconciliation (finding 4, M3)', () => {
    beforeEach(async () => {
        window.localStorage.clear();
        window.sessionStorage.clear();
        await resetPosIndexedDb();
        api.fetchPosProducts.mockReset();
        api.submitPosCheckout.mockReset();
    });

    afterEach(async () => {
        await resetPosIndexedDb();
    });

    it('on a price_changed 422 reloads the catalog, re-prices the cart, adjusts exact cash and asks to confirm again', async () => {
        api.fetchPosProducts.mockResolvedValueOnce([product(20000)]).mockResolvedValueOnce([product(25000)]);
        api.submitPosCheckout.mockRejectedValueOnce(
            Object.assign(new Error('422'), {
                response: {
                    status: 422,
                    data: {
                        message: 'Số tiền thanh toán chưa đủ.',
                        errors: { payments: ['Số tiền thanh toán chưa đủ.'] },
                        price_changed: true,
                        client_expected_total: 40000,
                        server_total: 50000,
                        price_delta: 10000,
                    },
                },
            })
        );

        const wrapper = mount(PosApp, { props: { currentUserId: 11, permissions: [] } });
        await waitForCatalogLoads(1);

        wrapper.findComponent(ProductGrid).vm.$emit('select-product', product(20000));
        wrapper.findComponent(ProductGrid).vm.$emit('select-product', product(20000));
        await flushPromises();
        wrapper.findComponent(CartPanel).vm.$emit('open-checkout');
        await flushPromises();

        const checkout = wrapper.findComponent(CheckoutModal);
        expect(checkout.props('totalPrice')).toBe(40000);
        expect(checkout.props('payments')[0].amount).toBe(40000);

        checkout.vm.$emit('confirm');
        await vi.waitFor(() => expect(api.fetchPosProducts).toHaveBeenCalledTimes(2));
        await flushPromises();

        expect(api.submitPosCheckout.mock.calls[0][0].client_expected_total).toBe(40000);
        expect(checkout.props('totalPrice')).toBe(50000);
        expect(checkout.props('items')[0].product_price).toBe(25000);
        expect(checkout.props('payments')[0].amount).toBe(50000);
        expect(checkout.props('error')).toContain('Giá đã thay đổi trên máy chủ');
        expect(checkout.props('error')).toContain('bấm Xác nhận lần nữa');
        expect(checkout.props('open')).toBe(true);

        api.submitPosCheckout.mockResolvedValueOnce({
            sale_id: 9,
            reference: 'SL-00009',
            total: 50000,
            paid: 50000,
            change: 0,
            due: 0,
            price_changed: false,
            price_delta: 0,
        });
        checkout.vm.$emit('confirm');
        await flushPromises();
        expect(api.submitPosCheckout).toHaveBeenCalledTimes(2);
        expect(api.submitPosCheckout.mock.calls[1][0].client_expected_total).toBe(50000);
        expect(api.submitPosCheckout.mock.calls[1][0].client_uuid).not.toBe(
            api.submitPosCheckout.mock.calls[0][0].client_uuid
        );
        wrapper.unmount();
    });

    it('re-prices a persisted cart when the catalog loads and tells the cashier', async () => {
        api.fetchPosProducts.mockResolvedValueOnce([product(20000)]);
        const first = mount(PosApp, { props: { currentUserId: 11 } });
        await waitForCatalogLoads(1);
        first.findComponent(ProductGrid).vm.$emit('select-product', product(20000));
        await flushPromises();
        first.unmount();

        api.fetchPosProducts.mockResolvedValueOnce([product(23000)]);
        const second = mount(PosApp, { props: { currentUserId: 11 } });
        await waitForCatalogLoads(2);

        expect(second.findComponent(CartPanel).props('items')[0].product_price).toBe(23000);
        expect(second.text()).toContain('Giá bán đã thay đổi, giỏ hàng được cập nhật theo giá mới');
        second.unmount();
    });

    it('clears e-invoice buyer info when switching to another order tab', async () => {
        api.fetchPosProducts.mockResolvedValue([product(20000)]);
        const wrapper = mount(PosApp, { props: { currentUserId: 11 } });
        await waitForCatalogLoads(1);

        const checkout = wrapper.findComponent(CheckoutModal);
        checkout.vm.$emit('update:einvoiceBuyer', {
            tax_code: '0312345678',
            company_name: 'Công ty A',
            company_address: '',
            email: '',
        });
        await flushPromises();
        expect(checkout.props('einvoiceBuyer').tax_code).toBe('0312345678');

        wrapper.findComponent({ name: 'OrderTabsBar' }).vm.$emit('add-tab');
        await flushPromises();
        expect(checkout.props('einvoiceBuyer').tax_code).toBe('');
        wrapper.unmount();
    });
});
