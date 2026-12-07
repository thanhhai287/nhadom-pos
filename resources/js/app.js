import './bootstrap.js';
import '@coreui/coreui/dist/js/coreui.bundle.min.js';
import { createApp } from 'vue';
import CustomerDisplayApp from './pos/CustomerDisplayApp.vue';
import PosApp from './pos/PosApp.vue';
import {
    formatVndInputDigits,
    initMoneyInputs,
    setMoneyInputValue,
    stripVndInputDigits,
    unmaskFormMoneyInputs,
} from './admin/moneyInput.js';
import { initShopStorefront } from './shop/storefrontCart.js';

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
        });
    } else {
        initMoneyInputs(document);
        initShopStorefront(document);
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
        navigator.serviceWorker.register('/build/sw.js').catch(() => {});
    });
}
