import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    SHOP_CART_STORAGE_KEY,
    SHOP_IDEMPOTENCY_KEY_PATTERN,
    createShopOrderIdempotency,
    initShopStorefront,
} from '../storefrontCart';

function mountShopDom() {
    document.head.innerHTML = '<meta name="csrf-token" content="t">';
    document.body.innerHTML = `
        <div id="nd-shop-root" data-order-url="/shop/orders">
            <form data-shop-checkout-form>
                <input name="customer_name" value="Nguyễn Văn A">
                <input name="customer_phone" value="0901234567">
                <div data-shop-form-error class="d-none"></div>
                <button type="submit" data-shop-submit-btn>Đặt hàng</button>
            </form>
        </div>
        <script type="application/json" id="nd-shop-catalog-data">[]</script>`;
}

describe('Review fixes — storefront order idempotency (M13)', () => {
    beforeEach(() => {
        window.localStorage.clear();
        window.localStorage.setItem(
            SHOP_CART_STORAGE_KEY,
            JSON.stringify([{ product_id: 3, product_name: 'Trà', unit_price: 50000, quantity: 2 }])
        );
        mountShopDom();
    });

    afterEach(() => {
        vi.restoreAllMocks();
        delete window.fetch;
    });

    it('keeps one valid idempotency key per checkout attempt until reset', () => {
        const idem = createShopOrderIdempotency();
        const key = idem.current();
        expect(key).toMatch(SHOP_IDEMPOTENCY_KEY_PATTERN);
        expect(idem.current()).toBe(key);
        idem.reset();
        expect(idem.current()).not.toBe(key);

        const fallback = createShopOrderIdempotency(() => 'bad key!');
        expect(fallback.current()).toMatch(SHOP_IDEMPOTENCY_KEY_PATTERN);
    });

    it('ignores a double submit while in flight and reuses the key after a network error', async () => {
        let rejectFirst;
        const fetchSpy = vi
            .fn()
            .mockImplementationOnce(() => new Promise((_, reject) => (rejectFirst = reject)))
            .mockResolvedValueOnce({ ok: true, json: async () => ({ redirect_url: null }) });
        window.fetch = fetchSpy;

        initShopStorefront(document);
        const form = document.querySelector('[data-shop-checkout-form]');
        const button = document.querySelector('[data-shop-submit-btn]');

        form.dispatchEvent(new Event('submit', { cancelable: true }));
        form.dispatchEvent(new Event('submit', { cancelable: true }));
        expect(fetchSpy).toHaveBeenCalledTimes(1);
        expect(button.disabled).toBe(true);

        rejectFirst(new TypeError('Failed to fetch'));
        await vi.waitFor(() => expect(button.disabled).toBe(false));

        form.dispatchEvent(new Event('submit', { cancelable: true }));
        await vi.waitFor(() => expect(fetchSpy).toHaveBeenCalledTimes(2));

        const firstBody = JSON.parse(fetchSpy.mock.calls[0][1].body);
        const secondBody = JSON.parse(fetchSpy.mock.calls[1][1].body);
        expect(firstBody.idempotency_key).toMatch(SHOP_IDEMPOTENCY_KEY_PATTERN);
        expect(secondBody.idempotency_key).toBe(firstBody.idempotency_key);
    });
});
