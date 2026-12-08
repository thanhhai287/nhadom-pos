import { clearCatalogCache } from './offline/posDb';
import { CART_STORAGE_KEY, LEGACY_CART_STORAGE_KEY } from './composables/useCart';
import { TABS_STORAGE_KEY } from './composables/useOrderTabs';
import { POS_FOCUS_MODE_STORAGE_KEY } from './composables/usePosFocusMode';

const LOGOUT_CLEANUP_TIMEOUT_MS = 1500;

/**
 * Remove every POS cart/tab snapshot (all users) and the focus-mode preference from localStorage,
 * so the next cashier on a shared terminal starts with the normal layout (header + logout visible).
 */
export function clearPosLocalStorage(storage = typeof window !== 'undefined' ? window.localStorage : null) {
    if (!storage || typeof storage.removeItem !== 'function') {
        return [];
    }

    const keysToRemove = [];
    try {
        for (let i = 0; i < storage.length; i += 1) {
            const key = storage.key(i);
            if (
                key === TABS_STORAGE_KEY ||
                (typeof key === 'string' && key.startsWith(`${TABS_STORAGE_KEY}:`)) ||
                key === CART_STORAGE_KEY ||
                key === LEGACY_CART_STORAGE_KEY ||
                key === POS_FOCUS_MODE_STORAGE_KEY
            ) {
                keysToRemove.push(key);
            }
        }
        for (const key of keysToRemove) {
            storage.removeItem(key);
        }
    } catch (err) {
        // Storage may be unavailable (private mode); nothing to clear then
    }
    return keysToRemove;
}

/**
 * Logout cleanup: carts/tabs and the cached catalog are removed. The offline ORDER queue is
 * deliberately kept — those are unsynced sales; they stay scoped to the cashier who made them.
 */
export async function clearPosBrowserStateOnLogout({
    storage,
    timeoutMs = LOGOUT_CLEANUP_TIMEOUT_MS,
} = {}) {
    clearPosLocalStorage(storage);
    await Promise.race([
        clearCatalogCache().catch(() => {}),
        new Promise((resolve) => setTimeout(resolve, timeoutMs)),
    ]);
}

/**
 * Hook the layout's logout form(s). The header submits it programmatically
 * (`document.getElementById('logout-form').submit()`), which fires no submit event, so the
 * form's submit() method is wrapped as well as its submit event.
 */
export function installPosLogoutCleanup(doc = typeof document !== 'undefined' ? document : null) {
    if (!doc || typeof doc.querySelectorAll !== 'function' || typeof HTMLFormElement === 'undefined') {
        return 0;
    }

    const forms = new Set([
        ...doc.querySelectorAll('form#logout-form'),
        ...doc.querySelectorAll('form[action$="/logout"]'),
    ]);
    const nativeSubmit = HTMLFormElement.prototype.submit;
    let hooked = 0;

    for (const form of forms) {
        if (form.dataset.ndPosLogoutHooked === '1') {
            continue;
        }
        form.dataset.ndPosLogoutHooked = '1';
        hooked += 1;

        let cleaning = false;
        const cleanupThenSubmit = () => {
            if (cleaning) {
                return;
            }
            cleaning = true;
            clearPosBrowserStateOnLogout()
                .catch(() => {})
                .finally(() => nativeSubmit.call(form));
        };

        form.submit = cleanupThenSubmit;
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            cleanupThenSubmit();
        });
    }

    return hooked;
}
