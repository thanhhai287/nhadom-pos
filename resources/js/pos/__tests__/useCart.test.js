import { beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import {
    CART_STORAGE_KEY,
    LEGACY_CART_STORAGE_KEY,
    useCart,
} from '../composables/useCart';

describe('useCart', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('adds, increments, decrements, removes items and computes totals reactively', () => {
        const cart = useCart();

        cart.addProduct({ id: 10, product_name: 'Cà phê sữa', product_price: 25000 });
        cart.addProduct({ id: 10, product_name: 'Cà phê sữa', product_price: 25000 });
        cart.addProduct({ id: 20, product_name: 'Trà đào', product_price: 35000 });

        expect(cart.items.value).toHaveLength(2);
        expect(cart.getProductQuantity(10)).toBe(2);
        expect(cart.getProductQuantity(20)).toBe(1);
        expect(cart.totalQuantity.value).toBe(3);
        expect(cart.totalPrice.value).toBe(85000);

        cart.decreaseItem(10);
        expect(cart.getProductQuantity(10)).toBe(1);
        expect(cart.totalPrice.value).toBe(60000);

        cart.decreaseItem(10);
        expect(cart.getProductQuantity(10)).toBe(0);
        expect(cart.items.value).toHaveLength(1);

        cart.removeItem(20);
        expect(cart.isEmpty.value).toBe(true);
        expect(cart.totalQuantity.value).toBe(0);
        expect(cart.totalPrice.value).toBe(0);
    });

    it('supports item notes and builds trimmed checkout payload', () => {
        const cart = useCart();
        cart.addProduct({ id: 5, product_name: 'Bạc xỉu', product_price: 30000 });

        cart.toggleNote(5);
        expect(cart.getItemByProductId(5).isShowNote).toBe(true);

        cart.updateNote(5, '  Ít đá, nhiều sữa  ');
        expect(cart.buildCheckoutItemsPayload()).toEqual([
            {
                product_id: 5,
                quantity: 1,
                note: 'Ít đá, nhiều sữa',
            },
        ]);
    });

    it('persists cart to nhadom.pos.cart.v1 and preserves unrelated localStorage keys on clear', async () => {
        window.localStorage.setItem('theme.preference', 'dark');

        const cart = useCart();
        cart.addProduct({ id: 1, product_name: 'Nước cam', product_price: 32000 });
        await nextTick();

        const stored = JSON.parse(window.localStorage.getItem(CART_STORAGE_KEY));
        expect(stored).toHaveLength(1);
        expect(stored[0].product_name).toBe('Nước cam');

        const reloaded = useCart();
        expect(reloaded.items.value).toHaveLength(1);
        expect(reloaded.totalPrice.value).toBe(32000);

        reloaded.clearCart();
        await nextTick();

        expect(window.localStorage.getItem(CART_STORAGE_KEY)).toBeNull();
        expect(window.localStorage.getItem('theme.preference')).toBe('dark');
    });

    it('migrates legacy shopItems key into nhadom.pos.cart.v1 automatically', () => {
        window.localStorage.setItem(
            LEGACY_CART_STORAGE_KEY,
            JSON.stringify([{ id: 9, product_name: 'Sinh tố bơ', product_price: 45000, quantity: 2 }])
        );

        const cart = useCart();
        expect(cart.items.value).toHaveLength(1);
        expect(cart.totalQuantity.value).toBe(2);
        expect(cart.totalPrice.value).toBe(90000);
        expect(window.localStorage.getItem(LEGACY_CART_STORAGE_KEY)).toBeNull();
        expect(window.localStorage.getItem(CART_STORAGE_KEY)).not.toBeNull();
    });

    it('regenerates idempotency client_uuid when cart mutates', async () => {
        const cart = useCart();
        cart.addProduct({ id: 3, product_name: 'Trà vải', product_price: 28000 });
        await nextTick();

        const firstUuid = cart.ensureClientUuid();
        expect(cart.ensureClientUuid()).toBe(firstUuid);

        cart.increaseItem(3);
        await nextTick();

        const secondUuid = cart.ensureClientUuid();
        expect(secondUuid).not.toBe(firstUuid);
    });
});
