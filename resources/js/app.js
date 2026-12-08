import './bootstrap.js';
import '@coreui/coreui/dist/js/coreui.bundle.min.js';
import { createApp } from 'vue';
import CustomerDisplayApp from './pos/CustomerDisplayApp.vue';
import PosApp from './pos/PosApp.vue';
import { initCommandPalette } from './admin/commandPalette.js';
import { initDatePresets } from './admin/datePresets.js';
import { initPasswordToggles } from './admin/passwordToggle.js';
import { initSettingsTabs } from './admin/settingsTabs.js';
import {
    formatVndInputDigits,
    initMoneyInputs,
    setMoneyInputValue,
    stripVndInputDigits,
    unmaskFormMoneyInputs,
} from './admin/moneyInput.js';
import { initShopStorefront } from './shop/storefrontCart.js';
import { installPosLogoutCleanup } from './pos/session.js';

if (typeof window !== 'undefined') {
    window.loadZxingBrowser = () => import('@zxing/browser');
    window.ndFormatVndInput = formatVndInputDigits;
    window.ndStripVndInput = stripVndInputDigits;
    window.ndSetMoneyInputValue = setMoneyInputValue;
    window.ndUnmaskFormMoneyInputs = unmaskFormMoneyInputs;
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            initMoneyInputs(document);
            initShopStorefront(document);
            installPosLogoutCleanup(document);
            initCommandPalette(document);
            initDatePresets(document);
            initSettingsTabs(document);
            initPasswordToggles(document);
        });
    } else {
        initMoneyInputs(document);
        initShopStorefront(document);
        installPosLogoutCleanup(document);
        initCommandPalette(document);
        initDatePresets(document);
        initSettingsTabs(document);
        initPasswordToggles(document);
    }
}

if (typeof window !== 'undefined' && typeof window.$ === 'function') {
    window.$(function () {
        window.$('[data-toggle="tooltip"]').tooltip();
    });
}

const mountElement = typeof document !== 'undefined' ? document.getElementById('app') : null;
if (mountElement) {
    const app = createApp({});
    app.component('pos', PosApp);
    app.component('pos-app', PosApp);
    app.component('customer-display-app', CustomerDisplayApp);
    app.mount(mountElement);
}

if (
    typeof window !== 'undefined' &&
    typeof navigator !== 'undefined' &&
    'serviceWorker' in navigator &&
    import.meta.env?.PROD
) {
    window.addEventListener('load', () => {
        // The worker is published at the web root (copied from /build/sw.js at build time) so its
        // scope covers /app/pos; a worker under /build/ could only control /build/* URLs.
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});

        // Drop the old, inert registration scoped to /build/.
        if (typeof navigator.serviceWorker.getRegistrations === 'function') {
            navigator.serviceWorker
                .getRegistrations()
                .then((registrations) => {
                    for (const registration of registrations) {
                        try {
                            if (new URL(registration.scope).pathname === '/build/') {
                                registration.unregister();
                            }
                        } catch (err) {
                            // ignore malformed scope
                        }
                    }
                })
                .catch(() => {});
        }
    });
}
