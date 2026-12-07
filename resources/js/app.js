import './bootstrap.js';
import '@coreui/coreui/dist/js/coreui.bundle.min.js';
import { createApp } from 'vue';
import PosApp from './pos/PosApp.vue';

if (typeof window !== 'undefined') {
    window.loadZxingBrowser = () => import('@zxing/browser');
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
    app.mount(mountElement);
}
