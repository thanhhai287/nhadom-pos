import 'fake-indexeddb/auto';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('../api', async (importOriginal) => {
    const actual = await importOriginal();
    return {
        ...actual,
        fetchPosProducts: vi.fn(async () => []),
        fetchPosCategories: vi.fn(async () => []),
        fetchPosPriceLists: vi.fn(async () => []),
        fetchPosPromotions: vi.fn(async () => []),
        fetchCurrentCashShift: vi.fn(async () => ({})),
    };
});

vi.mock('html2canvas', () => ({ default: vi.fn() }));

import PosApp from '../PosApp.vue';
import CartPanel from '../components/CartPanel.vue';
import CheckoutModal from '../components/CheckoutModal.vue';
import ProductCard from '../components/ProductCard.vue';
import { POS_FOCUS_MODE_STORAGE_KEY } from '../composables/usePosFocusMode';
import { resetPosIndexedDb } from '../offline/posDb';

describe('U3 — POS Focus Mode, Auto-Minimized Sidebar, Tactile Product/Cart Cards & Segmented Checkout Tiles', () => {
    beforeEach(async () => {
        window.localStorage.clear();
        window.sessionStorage.clear();
        document.body.className = 'c-app';
        document.body.innerHTML = '<div id="sidebar" class="c-sidebar nd-sidebar"></div>';
        await resetPosIndexedDb();
    });

    afterEach(async () => {
        document.body.className = '';
        document.body.innerHTML = '';
        await resetPosIndexedDb();
    });

    it('auto-minimizes #sidebar on mount and toggles pos-toggle-focus-mode with localStorage persistence', async () => {
        const wrapper = mount(PosApp, {
            props: { currentUserId: 1 },
        });
        await flushPromises();

        const sidebar = document.getElementById('sidebar');
        expect(sidebar.classList.contains('c-sidebar-minimized')).toBe(true);

        const toggleBtn = wrapper.get('[data-testid="pos-toggle-focus-mode"]');
        expect(toggleBtn.text()).toContain('Mở rộng quầy');
        expect(toggleBtn.attributes('aria-pressed')).toBe('false');
        expect(document.body.classList.contains('pos-focus-mode')).toBe(false);

        await toggleBtn.trigger('click');
        expect(toggleBtn.text()).toContain('Thu chuẩn');
        expect(toggleBtn.attributes('aria-pressed')).toBe('true');
        expect(document.body.classList.contains('pos-focus-mode')).toBe(true);
        expect(window.localStorage.getItem(POS_FOCUS_MODE_STORAGE_KEY)).toBe('1');

        await toggleBtn.trigger('click');
        expect(toggleBtn.text()).toContain('Mở rộng quầy');
        expect(toggleBtn.attributes('aria-pressed')).toBe('false');
        expect(document.body.classList.contains('pos-focus-mode')).toBe(false);
        expect(window.localStorage.getItem(POS_FOCUS_MODE_STORAGE_KEY)).toBe('0');

        // Turn focus mode back on and verify unmount cleans body class but preserves localStorage preference
        await toggleBtn.trigger('click');
        expect(window.localStorage.getItem(POS_FOCUS_MODE_STORAGE_KEY)).toBe('1');
        wrapper.unmount();
        expect(document.body.classList.contains('pos-focus-mode')).toBe(false);
        expect(window.localStorage.getItem(POS_FOCUS_MODE_STORAGE_KEY)).toBe('1');

        // Re-mounting restores focus mode from localStorage
        const restored = mount(PosApp, {
            props: { currentUserId: 1 },
        });
        await flushPromises();
        expect(restored.get('[data-testid="pos-toggle-focus-mode"]').text()).toContain('Thu chuẩn');
        expect(document.body.classList.contains('pos-focus-mode')).toBe(true);
        restored.unmount();
    });

    it('renders ProductCard price cleanly in card body and highlights in-cart state with top-right badge and stepper', async () => {
        const sampleProduct = {
            id: 42,
            product_name: 'Trà ô long sen vàng',
            product_code: 'SP-042',
            product_price: 45000,
            quantity: 20,
            formatted_stock: '20 ly',
            variants: [],
            product_is_discount: 0,
        };

        const card = mount(ProductCard, {
            props: {
                product: sampleProduct,
                cartQuantity: 0,
            },
        });

        expect(card.classes()).not.toContain('is-in-cart');
        expect(card.find('.pos-product-card__body .pos-product-card__price').text()).toBe('45.000 ₫');
        expect(card.find('.pos-product-card__media .pos-product-card__price').exists()).toBe(false);
        expect(card.find('.pos-product-card__cart-badge').exists()).toBe(false);

        await card.setProps({ cartQuantity: 3 });
        expect(card.classes()).toContain('is-in-cart');
        expect(card.get('.pos-product-card__cart-badge').text()).toBe('3');
        expect(card.get('.pos-product-card__qty').text()).toBe('3');
    });

    it('renders framed CartPanel summary with THANH TOÁN (F9) and 1-tap segmented payment tiles in CheckoutModal', async () => {
        const panel = mount(CartPanel, {
            props: {
                items: [
                    {
                        id: 7,
                        product_name: 'Bánh mì bơ tỏi',
                        product_price: 32000,
                        quantity: 2,
                        unit_name: 'Ổ',
                    },
                ],
                selectedItemId: 7,
                totalQuantity: 2,
                totalPrice: 64000,
            },
        });

        expect(panel.find('.pos-cart-line.is-selected').exists()).toBe(true);
        expect(panel.find('.pos-cart-panel__summary-label').text()).toBe('Tổng phải trả');
        expect(panel.find('.pos-cart-panel__checkout-btn').text()).toContain('THANH TOÁN (F9)');

        const modal = mount(CheckoutModal, {
            props: {
                open: true,
                items: [{ id: 7, product_name: 'Bánh mì bơ tỏi', product_price: 32000, quantity: 2 }],
                totalQuantity: 2,
                totalPrice: 64000,
                payments: [{ id: 1, method: 'cash', amount: 64000 }],
                quickCashSuggestions: [
                    { label: '64.000 ₫ (Đủ tiền)', amount: 64000, isExact: true },
                    { label: '100.000 ₫', amount: 100000, isExact: false },
                ],
            },
        });

        const cashTile = modal.get('[data-testid="pos-payment-tile-cash"]');
        const bankTile = modal.get('[data-testid="pos-payment-tile-bank_transfer"]');
        expect(cashTile.classes()).toContain('is-active');
        expect(bankTile.classes()).not.toContain('is-active');
        expect(cashTile.attributes('aria-pressed')).toBe('true');
        expect(bankTile.attributes('aria-pressed')).toBe('false');

        const quickBtns = modal.findAll('.pos-quick-cash__btn');
        expect(quickBtns[0].classes()).toContain('is-selected');
        expect(quickBtns[1].classes()).not.toContain('is-selected');

        await bankTile.trigger('click');
        expect(modal.emitted('update-payment')?.[0]?.[0]).toEqual({
            id: 1,
            method: 'bank_transfer',
            amount: 64000,
        });
    });
});
