import { beforeEach, describe, expect, it } from 'vitest';
import {
    SETTINGS_TAB_STORAGE_KEY,
    initSettingsTabs,
    panelHasValidationError,
} from '../admin/settingsTabs.js';

function createMemoryStorage() {
    const store = new Map();
    return {
        getItem(key) {
            return store.has(key) ? store.get(key) : null;
        },
        setItem(key, value) {
            store.set(key, String(value));
        },
        removeItem(key) {
            store.delete(key);
        },
        clear() {
            store.clear();
        },
    };
}

function renderSettingsShellHtml({ extraTaxInputClass = '', errorFieldsJson = '[]' } = {}) {
    return `
        <div class="nd-settings-shell" data-settings-shell data-error-fields='${errorFieldsJson}'>
            <nav class="nd-settings-nav" role="tablist" aria-label="Danh mục cài đặt hệ thống">
                <button type="button" role="tab" id="settings-tab-store" aria-controls="settings-panel-store" aria-selected="true" data-settings-tab="store">
                    Cửa hàng &amp; Email
                </button>
                <button type="button" role="tab" id="settings-tab-vietqr" aria-controls="settings-panel-vietqr" aria-selected="false" data-settings-tab="vietqr">
                    Thanh toán VietQR
                </button>
                <button type="button" role="tab" id="settings-tab-tax" aria-controls="settings-panel-tax" aria-selected="false" data-settings-tab="tax">
                    Thuế &amp; Hóa đơn điện tử
                </button>
            </nav>
            <div class="nd-settings-content">
                <section id="settings-panel-store" role="tabpanel" aria-labelledby="settings-tab-store" data-settings-panel="store">
                    <form>
                        <label for="company_name">Tên cửa hàng <span class="text-danger">*</span></label>
                        <input id="company_name" name="company_name" class="form-control" value="Nha Dom POS">
                    </form>
                </section>
                <section id="settings-panel-vietqr" role="tabpanel" aria-labelledby="settings-tab-vietqr" data-settings-panel="vietqr" hidden>
                    <form>
                        <input id="bank_account_no" name="bank_account_no" class="form-control" value="0071009988776">
                    </form>
                </section>
                <section id="settings-panel-tax" role="tabpanel" aria-labelledby="settings-tab-tax" data-settings-panel="tax" hidden>
                    <div id="tax-settings-card">
                        <form>
                            <label for="tax_code">Mã số thuế <span class="text-danger">*</span></label>
                            <input id="tax_code" name="tax_code" class="form-control ${extraTaxInputClass}" value="">
                        </form>
                    </div>
                </section>
            </div>
        </div>
    `;
}

describe('Vertical Tabbed Settings Shell (U5 — settingsTabs.js)', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        window.history.replaceState(null, '', '/settings');
    });

    it('switches panels on click, updates ARIA attributes, and syncs URL hash & sessionStorage', () => {
        document.body.innerHTML = renderSettingsShellHtml();
        const storage = createMemoryStorage();
        const controller = initSettingsTabs(document, { storage });

        expect(controller.getActiveTab()).toBe('store');
        expect(document.getElementById('settings-panel-store').hidden).toBe(false);
        expect(document.getElementById('settings-panel-vietqr').hidden).toBe(true);
        expect(document.getElementById('settings-tab-store').getAttribute('aria-selected')).toBe('true');
        expect(document.getElementById('settings-tab-vietqr').getAttribute('aria-selected')).toBe('false');

        document.getElementById('settings-tab-vietqr').click();

        expect(controller.getActiveTab()).toBe('vietqr');
        expect(document.getElementById('settings-panel-store').hidden).toBe(true);
        expect(document.getElementById('settings-panel-vietqr').hidden).toBe(false);
        expect(document.getElementById('settings-tab-vietqr').getAttribute('aria-selected')).toBe('true');
        expect(document.getElementById('settings-tab-vietqr').getAttribute('tabindex')).toBe('0');
        expect(document.getElementById('settings-tab-store').getAttribute('tabindex')).toBe('-1');
        expect(window.location.hash).toBe('#tab-vietqr');
        expect(storage.getItem(SETTINGS_TAB_STORAGE_KEY)).toBe('vietqr');
    });

    it('restores initial tab from URL hash (#tab-vietqr or nested card anchor #tax-settings-card) and sessionStorage', () => {
        const storage = createMemoryStorage();
        storage.setItem(SETTINGS_TAB_STORAGE_KEY, 'vietqr');

        // 1. sessionStorage fallback when URL has no hash
        document.body.innerHTML = renderSettingsShellHtml();
        const ctrlFromStorage = initSettingsTabs(document, { storage });
        expect(ctrlFromStorage.getActiveTab()).toBe('vietqr');

        // 2. Explicit #tab-tax hash overrides sessionStorage
        document.body.innerHTML = renderSettingsShellHtml();
        window.history.replaceState(null, '', '/settings#tab-tax');
        const ctrlFromTabHash = initSettingsTabs(document, { storage });
        expect(ctrlFromTabHash.getActiveTab()).toBe('tax');

        // 3. Deep anchor #tax-settings-card inside panel resolves to 'tax' tab
        document.body.innerHTML = renderSettingsShellHtml();
        storage.setItem(SETTINGS_TAB_STORAGE_KEY, 'store');
        window.history.replaceState(null, '', '/settings#tax-settings-card');
        const ctrlFromCardAnchor = initSettingsTabs(document, { storage });
        expect(ctrlFromCardAnchor.getActiveTab()).toBe('tax');
    });

    it('automatically jumps to the tab containing .is-invalid or validation errors, ignoring required-field asterisks', () => {
        const storage = createMemoryStorage();
        storage.setItem(SETTINGS_TAB_STORAGE_KEY, 'store');
        window.history.replaceState(null, '', '/settings#tab-store');

        document.body.innerHTML = renderSettingsShellHtml({ extraTaxInputClass: 'is-invalid' });

        // Store panel only has `<label>...<span class="text-danger">*</span></label>`, NOT an error
        expect(panelHasValidationError(document.getElementById('settings-panel-store'))).toBe(false);
        expect(panelHasValidationError(document.getElementById('settings-panel-tax'))).toBe(true);

        const controller = initSettingsTabs(document, { storage });
        expect(controller.getActiveTab()).toBe('tax');
        expect(document.getElementById('settings-panel-tax').hidden).toBe(false);
        expect(document.getElementById('settings-panel-store').hidden).toBe(true);
        expect(window.location.hash).toBe('#tab-tax');
    });

    it('also detects server validation error field names passed via data-error-fields', () => {
        const storage = createMemoryStorage();
        document.body.innerHTML = renderSettingsShellHtml({
            errorFieldsJson: JSON.stringify(['bank_account_no']),
        });

        const controller = initSettingsTabs(document, { storage });
        expect(controller.getActiveTab()).toBe('vietqr');
        expect(document.getElementById('settings-panel-vietqr').hidden).toBe(false);
    });

    it('supports keyboard ArrowDown/ArrowUp/Home/End navigation across role="tab" buttons', () => {
        document.body.innerHTML = renderSettingsShellHtml();
        const storage = createMemoryStorage();
        const controller = initSettingsTabs(document, { storage });

        const storeTab = document.getElementById('settings-tab-store');
        storeTab.focus();
        storeTab.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));

        expect(controller.getActiveTab()).toBe('vietqr');
        expect(document.activeElement).toBe(document.getElementById('settings-tab-vietqr'));

        document
            .getElementById('settings-tab-vietqr')
            .dispatchEvent(new KeyboardEvent('keydown', { key: 'End', bubbles: true }));
        expect(controller.getActiveTab()).toBe('tax');

        document
            .getElementById('settings-tab-tax')
            .dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
        expect(controller.getActiveTab()).toBe('store');

        document
            .getElementById('settings-tab-store')
            .dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', bubbles: true }));
        expect(controller.getActiveTab()).toBe('tax');

        document
            .getElementById('settings-tab-tax')
            .dispatchEvent(new KeyboardEvent('keydown', { key: 'Home', bubbles: true }));
        expect(controller.getActiveTab()).toBe('store');
    });
});
