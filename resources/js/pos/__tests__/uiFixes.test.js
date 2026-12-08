import 'fake-indexeddb/auto';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const zxingState = vi.hoisted(() => ({ resolveStart: null, controls: null }));

vi.mock('@zxing/browser', () => ({
    BrowserMultiFormatReader: class {
        decodeFromConstraints() {
            return new Promise((resolve) => {
                zxingState.resolveStart = () => resolve(zxingState.controls);
            });
        }
    },
}));

import CameraScannerModal from '../components/CameraScannerModal.vue';
import CheckoutModal from '../components/CheckoutModal.vue';
import { resolveTrappedFocusTarget } from '../composables/useFocusTrap';
import { isActivationTarget, isEditableTarget } from '../composables/useShortcutGuard';
import { buildTabsStorageKey, TABS_STORAGE_KEY } from '../composables/useOrderTabs';
import { enqueueOfflineOrder, getOfflineOrders, resetPosIndexedDb, saveCatalogToIndexedDb, loadCatalogFromIndexedDb } from '../offline/posDb';
import { clearPosLocalStorage, installPosLogoutCleanup } from '../session';
import { POS_FOCUS_MODE_STORAGE_KEY } from '../composables/usePosFocusMode';

describe('Review fixes — POS UI (camera, shortcuts, focus trap, logout)', () => {
    beforeEach(async () => {
        window.localStorage.clear();
        await resetPosIndexedDb();
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('releases the camera when the scanner modal is closed before the stream started (M4)', async () => {
        Object.defineProperty(navigator, 'mediaDevices', {
            configurable: true,
            value: { getUserMedia: vi.fn() },
        });
        zxingState.controls = { stop: vi.fn() };

        const wrapper = mount(CameraScannerModal, { props: { open: false }, attachTo: document.body });
        await wrapper.setProps({ open: true });
        await vi.waitFor(() => expect(zxingState.resolveStart).toBeTypeOf('function'));

        await wrapper.setProps({ open: false });
        zxingState.resolveStart();
        await flushPromises();

        expect(zxingState.controls.stop).toHaveBeenCalledTimes(1);
        wrapper.unmount();
    });

    it('does not treat buttons/links as places where Enter may be hijacked; detects text fields (M5)', () => {
        const input = document.createElement('input');
        const checkbox = Object.assign(document.createElement('input'), { type: 'checkbox' });
        const textarea = document.createElement('textarea');
        const button = document.createElement('button');
        const link = Object.assign(document.createElement('a'), { href: '/x' });
        const div = document.createElement('div');

        expect(isEditableTarget(input)).toBe(true);
        expect(isEditableTarget(textarea)).toBe(true);
        expect(isEditableTarget(checkbox)).toBe(false);
        expect(isEditableTarget(button)).toBe(false);
        expect(isActivationTarget(button)).toBe(true);
        expect(isActivationTarget(link)).toBe(true);
        expect(isActivationTarget(checkbox)).toBe(true);
        expect(isActivationTarget(div)).toBe(false);
        expect(isActivationTarget(document.body)).toBe(false);
    });

    it('wraps Tab focus inside the checkout dialog and focuses it on open (M14)', async () => {
        const container = document.createElement('div');
        container.innerHTML = '<button id="a">A</button><input id="b"><button id="c" disabled>C</button><button id="d">D</button>';
        document.body.appendChild(container);
        const outside = document.createElement('button');
        document.body.appendChild(outside);

        const [first, , , last] = container.children;
        expect(resolveTrappedFocusTarget(container, last, false)).toBe(first);
        expect(resolveTrappedFocusTarget(container, first, true)).toBe(last);
        expect(resolveTrappedFocusTarget(container, outside, false)).toBe(first);
        expect(resolveTrappedFocusTarget(container, first, false)).toBeNull();

        const opener = document.createElement('button');
        document.body.appendChild(opener);
        opener.focus();

        const wrapper = mount(CheckoutModal, {
            attachTo: document.body,
            props: {
                open: true,
                items: [{ id: 1, product_name: 'A', product_price: 1000, quantity: 1 }],
                totalQuantity: 1,
                totalPrice: 1000,
                payments: [{ id: 1, method: 'cash', amount: 1000 }],
            },
        });
        await flushPromises();
        const dialog = wrapper.get('.pos-checkout-drawer').element;
        expect(wrapper.get('[role="dialog"]').attributes('aria-labelledby')).toBe('pos-checkout-dialog-title');
        expect(dialog.contains(document.activeElement)).toBe(true);

        await wrapper.setProps({ open: false });
        await flushPromises();
        expect(document.activeElement).toBe(opener);
        wrapper.unmount();
    });

    it('forgets a manually expanded e-invoice section when the checkout closes (M3)', async () => {
        const wrapper = mount(CheckoutModal, {
            props: {
                open: true,
                items: [{ id: 1, product_name: 'A', product_price: 1000, quantity: 1 }],
                totalQuantity: 1,
                totalPrice: 1000,
                payments: [{ id: 1, method: 'cash', amount: 1000 }],
            },
        });
        await wrapper.get('[data-testid="pos-einvoice-toggle"]').trigger('click');
        expect(wrapper.find('[data-testid="pos-einvoice-panel"]').exists()).toBe(true);

        await wrapper.setProps({ open: false });
        await wrapper.setProps({ open: true });
        expect(wrapper.find('[data-testid="pos-einvoice-panel"]').exists()).toBe(false);
    });

    it('logout clears every user\'s POS carts and the cached catalog but keeps unsynced orders (finding 3)', async () => {
        window.localStorage.setItem(TABS_STORAGE_KEY, '{}');
        window.localStorage.setItem(buildTabsStorageKey(5), '{}');
        window.localStorage.setItem(buildTabsStorageKey(6), '{}');
        window.localStorage.setItem('nhadom.shop.cart.v1', '[]');
        await saveCatalogToIndexedDb({ products: [{ id: 1 }], ownerUserId: 5 });
        await enqueueOfflineOrder({ client_uuid: 'unsynced', client_expected_total: 1 });

        document.body.innerHTML =
            '<a id="logout-link" href="#" onclick="event.preventDefault(); document.getElementById(\'logout-form\').submit();">Đăng xuất</a>' +
            '<form id="logout-form" action="http://localhost/logout" method="POST"></form>';
        const nativeSubmit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});

        expect(installPosLogoutCleanup(document)).toBe(1);
        expect(installPosLogoutCleanup(document)).toBe(0);

        document.getElementById('logout-link').click();
        await vi.waitFor(() => expect(nativeSubmit).toHaveBeenCalledTimes(1));

        expect(window.localStorage.getItem(TABS_STORAGE_KEY)).toBeNull();
        expect(window.localStorage.getItem(buildTabsStorageKey(5))).toBeNull();
        expect(window.localStorage.getItem(buildTabsStorageKey(6))).toBeNull();
        expect(window.localStorage.getItem('nhadom.shop.cart.v1')).toBe('[]');
        expect((await loadCatalogFromIndexedDb()).hasCachedCatalog).toBe(false);
        expect(await getOfflineOrders()).toHaveLength(1);

        expect(clearPosLocalStorage(window.localStorage)).toEqual([]);
    });

    it('logout clears the POS focus-mode preference so the next cashier sees the header', () => {
        window.localStorage.setItem(POS_FOCUS_MODE_STORAGE_KEY, '1');
        window.localStorage.setItem('nhadom.shop.cart.v1', '[]');

        expect(clearPosLocalStorage(window.localStorage)).toContain(POS_FOCUS_MODE_STORAGE_KEY);
        expect(window.localStorage.getItem(POS_FOCUS_MODE_STORAGE_KEY)).toBeNull();
        expect(window.localStorage.getItem('nhadom.shop.cart.v1')).toBe('[]');
    });
});
