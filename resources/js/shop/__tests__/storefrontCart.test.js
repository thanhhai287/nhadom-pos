import { beforeEach, describe, expect, it } from 'vitest';
import {
    SHOP_CART_STORAGE_KEY,
    addItemToShopCart,
    clearShopCart,
    formatShopVnd,
    loadShopCart,
    saveShopCart,
    summarizeShopCart,
    updateShopCartQuantity,
} from '../storefrontCart';

describe('T37 Public Storefront localStorage Cart', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('persists cart lines by product + variant + unit in localStorage and computes VND summary and order payload', () => {
        let items = loadShopCart();
        expect(items).toEqual([]);

        items = addItemToShopCart(items, {
            product_id: 10,
            product_name: 'Trà Ô Long Cầu Đất',
            variant_id: 3,
            variant_label: 'Hộp 250g',
            product_unit_id: null,
            unit_name: 'Hộp',
            unit_price: 85000,
            quantity: 2,
        });

        // Adding same product + same variant increments quantity
        items = addItemToShopCart(items, {
            product_id: 10,
            product_name: 'Trà Ô Long Cầu Đất',
            variant_id: 3,
            variant_label: 'Hộp 250g',
            unit_name: 'Hộp',
            unit_price: 85000,
            quantity: 1,
        });

        // Adding same product with different variant creates a separate line
        items = addItemToShopCart(items, {
            product_id: 10,
            product_name: 'Trà Ô Long Cầu Đất',
            variant_id: 4,
            variant_label: 'Hộp 500g',
            unit_name: 'Hộp',
            unit_price: 160000,
            quantity: 1,
        });

        saveShopCart(items);
        expect(window.localStorage.getItem(SHOP_CART_STORAGE_KEY)).toBeTruthy();

        const reloaded = loadShopCart();
        expect(reloaded).toHaveLength(2);
        expect(reloaded[0].quantity).toBe(3);
        expect(reloaded[1].quantity).toBe(1);

        const summary = summarizeShopCart(reloaded);
        expect(summary.totalQuantity).toBe(4);
        expect(summary.totalPrice).toBe(3 * 85000 + 160000);
        expect(formatShopVnd(summary.totalPrice)).toBe('415.000 ₫');
        expect(summary.orderItemsPayload).toEqual([
            { product_id: 10, quantity: 3, variant_id: 3 },
            { product_id: 10, quantity: 1, variant_id: 4 },
        ]);

        // Decrementing to 0 removes the line
        const afterRemove = updateShopCartQuantity(reloaded, reloaded[1].line_key, 0);
        expect(afterRemove).toHaveLength(1);

        clearShopCart();
        expect(loadShopCart()).toEqual([]);
    });
});
