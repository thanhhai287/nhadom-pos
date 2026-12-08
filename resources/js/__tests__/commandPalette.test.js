import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    collectCommandItems,
    filterCommandItems,
    initCommandPalette,
    normalizeVietnameseSearch,
} from '../admin/commandPalette.js';

function mountSampleAppShell({ includeReports = true, includeStocktakes = true } = {}) {
    document.body.innerHTML = `
        <div class="c-sidebar c-sidebar-light nd-sidebar" id="sidebar">
            <ul class="c-sidebar-nav">
                <li class="c-sidebar-nav-item c-active">
                    <a class="c-sidebar-nav-link" href="/home">
                        <i class="c-sidebar-nav-icon bi bi-house"></i> Trang chủ
                    </a>
                </li>
                <li class="c-sidebar-nav-item c-sidebar-nav-dropdown">
                    <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
                        <i class="c-sidebar-nav-icon bi bi-cart-check"></i> Bán hàng
                        <span class="badge badge-danger">4</span>
                    </a>
                    <ul class="c-sidebar-nav-dropdown-items">
                        <li class="c-sidebar-nav-item">
                            <a class="c-sidebar-nav-link" href="/app/pos">
                                <i class="c-sidebar-nav-icon bi bi-shop"></i> Bán hàng tại quầy (POS)
                            </a>
                        </li>
                        <li class="c-sidebar-nav-item">
                            <a class="c-sidebar-nav-link" href="/online-orders">
                                <i class="c-sidebar-nav-icon bi bi-globe2"></i> Đơn đặt hàng Online
                                <span class="badge badge-danger">4</span>
                            </a>
                        </li>
                    </ul>
                </li>
                ${includeStocktakes ? `
                <li class="c-sidebar-nav-item c-sidebar-nav-dropdown">
                    <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
                        <i class="c-sidebar-nav-icon bi bi-clipboard-check"></i> Kho
                    </a>
                    <ul class="c-sidebar-nav-dropdown-items">
                        <li class="c-sidebar-nav-item">
                            <a class="c-sidebar-nav-link" href="/stocktakes">
                                <i class="c-sidebar-nav-icon bi bi-upc-scan"></i> Kiểm kho
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="c-sidebar-nav-item c-sidebar-nav-dropdown">
                    <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
                        <i class="c-sidebar-nav-icon bi bi-wallet2"></i> Sổ quỹ
                    </a>
                    <ul class="c-sidebar-nav-dropdown-items">
                        <li class="c-sidebar-nav-item">
                            <a class="c-sidebar-nav-link" href="/cashbook">
                                <i class="c-sidebar-nav-icon bi bi-journal-text"></i> Phiếu thu / chi
                            </a>
                        </li>
                    </ul>
                </li>
                ` : ''}
                ${includeReports ? `
                <li class="c-sidebar-nav-item c-sidebar-nav-dropdown">
                    <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
                        <i class="c-sidebar-nav-icon bi bi-graph-up"></i> Báo cáo
                    </a>
                    <ul class="c-sidebar-nav-dropdown-items">
                        <li class="c-sidebar-nav-item">
                            <a class="c-sidebar-nav-link" href="/reports/end-of-day">
                                <i class="c-sidebar-nav-icon bi bi-calendar-check"></i> Báo cáo cuối ngày
                            </a>
                        </li>
                        <li class="c-sidebar-nav-item">
                            <a class="c-sidebar-nav-link" href="/reports/profit-loss">
                                <i class="c-sidebar-nav-icon bi bi-pie-chart"></i> Báo cáo lãi lỗ
                            </a>
                        </li>
                    </ul>
                </li>
                ` : ''}
            </ul>
        </div>
        <header class="c-header nd-header">
            <button type="button" data-command-palette-trigger data-testid="command-palette-trigger">
                Tìm nhanh chức năng...
            </button>
            <div class="nd-quick-create-menu">
                <a href="/purchases/create" data-quick-create-item><i class="bi bi-bag-plus"></i> Tạo phiếu nhập hàng</a>
            </div>
        </header>
    `;
}

describe('Ctrl+K Vietnamese Command Palette (U2)', () => {
    let paletteApi = null;

    beforeEach(() => {
        document.body.innerHTML = '';
        delete document.body.dataset.ndCommandPaletteMounted;
        delete document.__ndCommandPaletteApi;
    });

    afterEach(() => {
        if (paletteApi) {
            paletteApi.destroy();
            paletteApi = null;
        }
    });

    it('normalizes Vietnamese diacritics and đ/Đ accurately', () => {
        expect(normalizeVietnameseSearch('Kiểm kho & Điều chỉnh')).toBe('kiem kho dieu chinh');
        expect(normalizeVietnameseSearch('Sổ quỹ — Phiếu thu / chi')).toBe('so quy phieu thu / chi');
        expect(normalizeVietnameseSearch('Đơn đặt hàng Online')).toBe('don dat hang online');
        expect(normalizeVietnameseSearch('Báo cáo lãi lỗ (KQKD)')).toBe('bao cao lai lo kqkd');
    });

    it('opens and closes via Ctrl+K, Cmd+K, trigger button, Escape, and backdrop click', () => {
        mountSampleAppShell();
        const navigate = vi.fn();
        paletteApi = initCommandPalette(document, { navigate });

        const modal = document.querySelector('[data-testid="command-palette-modal"]');
        expect(modal).toBeTruthy();
        expect(modal.hidden).toBe(true);

        // Open via Ctrl+K
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true }));
        expect(modal.hidden).toBe(false);
        expect(paletteApi.isOpen()).toBe(true);

        // Toggle closed via Cmd+K (metaKey)
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'K', metaKey: true, bubbles: true }));
        expect(modal.hidden).toBe(true);

        // Open via Header trigger button click
        document.querySelector('[data-testid="command-palette-trigger"]').click();
        expect(modal.hidden).toBe(false);

        // Close via Escape
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        expect(modal.hidden).toBe(true);

        // Re-open and close via backdrop click
        paletteApi.open();
        expect(modal.hidden).toBe(false);
        modal.querySelector('[data-command-palette-backdrop]').click();
        expect(modal.hidden).toBe(true);
    });

    it('filters Vietnamese menu items without diacritics (kiem kho, so quy, lai lo, pos, don dat) and respects RBAC DOM', () => {
        mountSampleAppShell({ includeReports: true, includeStocktakes: true });
        const items = collectCommandItems(document);

        // Numeric notification badges ("4") are stripped cleanly from menu titles and group names
        const onlineItem = items.find((it) => it.href === '/online-orders');
        expect(onlineItem.title).toBe('Đơn đặt hàng Online');
        expect(onlineItem.group).toBe('Bán hàng');

        expect(filterCommandItems(items, 'kiem kho')[0]?.href).toBe('/stocktakes');
        expect(filterCommandItems(items, 'so quy')[0]?.href).toBe('/cashbook');
        expect(filterCommandItems(items, 'lai lo')[0]?.href).toBe('/reports/profit-loss');
        expect(filterCommandItems(items, 'pos')[0]?.href).toBe('/app/pos');
        expect(filterCommandItems(items, 'don dat')[0]?.href).toBe('/online-orders');
        expect(filterCommandItems(items, 'tao phieu nhap')[0]?.href).toBe('/purchases/create');

        // Restricted role (e.g. Cashier without Reports or Stocktakes in DOM) never sees unauthorized items
        mountSampleAppShell({ includeReports: false, includeStocktakes: false });
        const cashierItems = collectCommandItems(document);
        expect(filterCommandItems(cashierItems, 'lai lo')).toHaveLength(0);
        expect(filterCommandItems(cashierItems, 'kiem kho')).toHaveLength(0);
        expect(filterCommandItems(cashierItems, 'pos')[0]?.href).toBe('/app/pos');
    });

    it('navigates items using ArrowDown, ArrowUp, and Enter keys', () => {
        mountSampleAppShell();
        const navigate = vi.fn();
        paletteApi = initCommandPalette(document, { navigate });

        paletteApi.open();
        const input = document.querySelector('[data-testid="command-palette-input"]');

        // Filter to "bao cao" -> yields 2 report items: Báo cáo cuối ngày, Báo cáo lãi lỗ
        input.value = 'bao cao';
        input.dispatchEvent(new Event('input', { bubbles: true }));

        const options = document.querySelectorAll('[data-testid="command-palette-results"] li[role="option"]');
        expect(options).toHaveLength(2);
        expect(options[0].getAttribute('aria-selected')).toBe('true');

        // Move down to 2nd item ("Báo cáo lãi lỗ")
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        expect(options[0].getAttribute('aria-selected')).toBe('false');
        expect(options[1].getAttribute('aria-selected')).toBe('true');

        // Press Enter -> closes palette and navigates to /reports/profit-loss
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        expect(paletteApi.isOpen()).toBe(false);
        expect(navigate).toHaveBeenCalledTimes(1);
        expect(navigate.mock.calls[0][0]).toBe('/reports/profit-loss');
    });

    it('ignores Enter/arrows while a Vietnamese IME is composing and lets focused buttons handle Enter', () => {
        mountSampleAppShell();
        const navigate = vi.fn();
        paletteApi = initCommandPalette(document, { navigate });

        paletteApi.open();
        const input = document.querySelector('[data-testid="command-palette-input"]');
        input.value = 'bao cao';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        const options = document.querySelectorAll('[data-testid="command-palette-results"] li[role="option"]');

        // IME commit (isComposing) must not move the highlight or navigate
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', isComposing: true, bubbles: true }));
        expect(options[0].getAttribute('aria-selected')).toBe('true');
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', isComposing: true, bubbles: true }));
        expect(navigate).not.toHaveBeenCalled();
        expect(paletteApi.isOpen()).toBe(true);

        // Enter on a focused button (e.g. close) is left to the button, not hijacked into navigation
        const closeButton = document.querySelector('[data-testid="command-palette-modal"] button');
        const enterOnButton = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        closeButton.dispatchEvent(enterOnButton);
        expect(enterOnButton.defaultPrevented).toBe(false);
        expect(navigate).not.toHaveBeenCalled();

        // Plain Enter from the input still navigates to the highlighted item
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        expect(navigate).toHaveBeenCalledTimes(1);
        expect(navigate.mock.calls[0][0]).toBe('/reports/end-of-day');
    });
});
