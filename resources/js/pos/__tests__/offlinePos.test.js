import 'fake-indexeddb/auto';
import fs from 'node:fs';
import path from 'node:path';
import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { getCsrfToken, setCsrfToken } from '../api';
import CheckoutModal from '../components/CheckoutModal.vue';
import OfflineQueueModal from '../components/OfflineQueueModal.vue';
import PaymentSuccess from '../components/PaymentSuccess.vue';
import {
    getOfflineOrders,
    loadCatalogFromIndexedDb,
    resetPosIndexedDb,
    saveCatalogToIndexedDb,
    updateCachedProductsStock,
} from '../offline/posDb';
import {
    OFFLINE_CASH_ONLY_MESSAGE,
    OFFLINE_SESSION_EXPIRED_MESSAGE,
    useOfflineQueue,
    validateOfflineCheckout,
} from '../offline/useOfflineQueue';

describe('T35 PWA, IndexedDB catalog & offline POS queue', () => {
    beforeEach(async () => {
        window.localStorage.clear();
        await resetPosIndexedDb();
        document.head.innerHTML = '<meta name="csrf-token" content="initial-csrf-token">';
    });

    afterEach(async () => {
        await resetPosIndexedDb();
        vi.restoreAllMocks();
    });

    it('persists and restores products, categories, price lists, promotions, and local stock updates in IndexedDB', async () => {
        const sampleProducts = [
            {
                id: 202,
                product_name: 'Sữa tươi Vinamilk 1L',
                product_code: 'SP-202',
                barcode: '8934673123456',
                category_id: 2,
                product_price: 34000,
                quantity: 25,
                units: [{ id: 11, unit_name: 'Hộp', ratio: 1, price: 34000 }],
                variants: [],
            },
            {
                id: 101,
                product_name: 'Cà phê rang xay 500g',
                product_code: 'SP-101',
                barcode: '8938505999111',
                category_id: 1,
                product_price: 95000,
                quantity: 12,
                units: [],
                variants: [],
            },
        ];
        const sampleCategories = [
            { id: 2, category_name: 'Sữa & Đồ uống' },
            { id: 1, category_name: 'Cà phê & Trà' },
        ];
        const samplePriceLists = [{ id: 5, name: 'Giá sỉ đại lý', items: [] }];
        const samplePromotions = [{ id: 9, name: 'Mua 2 giảm 10%', type: 'order_discount' }];

        await saveCatalogToIndexedDb({
            products: sampleProducts,
            categories: sampleCategories,
            priceLists: samplePriceLists,
            promotions: samplePromotions,
        });

        const loaded = await loadCatalogFromIndexedDb();
        expect(loaded.hasCachedCatalog).toBe(true);
        // Preserves original server ordering (202 before 101)
        expect(loaded.products.map((p) => p.id)).toEqual([202, 101]);
        expect(loaded.categories.map((c) => c.id)).toEqual([2, 1]);
        expect(loaded.priceLists).toEqual(samplePriceLists);
        expect(loaded.promotions).toEqual(samplePromotions);

        // Update stock after an offline sale
        sampleProducts[0].quantity = 23;
        await updateCachedProductsStock(sampleProducts);
        const afterSale = await loadCatalogFromIndexedDb();
        expect(afterSale.products[0].quantity).toBe(23);
    });

    it('restricts offline checkout to Cash only in validation, queue, CheckoutModal, and PaymentSuccess', async () => {
        expect(
            validateOfflineCheckout({
                payments: [{ method: 'bank_transfer', amount: 100000 }],
                shortfall: 0,
            })
        ).toEqual({
            valid: false,
            message: OFFLINE_CASH_ONLY_MESSAGE,
        });

        expect(
            validateOfflineCheckout({
                payments: [{ method: 'cash', amount: 50000 }],
                shortfall: 50000,
            }).valid
        ).toBe(false);

        const queue = useOfflineQueue({ initialOnline: false });
        await expect(
            queue.queueOfflineSale({
                payload: {
                    client_uuid: '11111111-1111-4111-8111-111111111111',
                    client_expected_total: 100000,
                    payments: [{ method: 'card', amount: 100000 }],
                    items: [{ product_id: 1, quantity: 1 }],
                },
            })
        ).rejects.toThrow(OFFLINE_CASH_ONLY_MESSAGE);

        const checkoutWrapper = mount(CheckoutModal, {
            props: {
                open: true,
                isOffline: true,
                customer: { id: 5, customer_name: 'Nguyễn Văn A', points: 500 },
                items: [{ id: 1, product_name: 'Gạo ST25', product_price: 180000, quantity: 1 }],
                totalQuantity: 1,
                totalPrice: 180000,
                payments: [{ id: 1, method: 'cash', amount: 200000 }],
                canSellOnCredit: true,
                sellOnCredit: false,
            },
        });

        expect(checkoutWrapper.get('[data-testid="pos-offline-cash-only-notice"]').text()).toContain(
            'Đang ngoại tuyến: chỉ hỗ trợ thanh toán Tiền mặt'
        );
        expect(checkoutWrapper.find('.pos-multi-payments__add-btn').exists()).toBe(false);
        const methodOptions = checkoutWrapper.findAll('.pos-multi-payments__method-select option');
        expect(methodOptions).toHaveLength(1);
        expect(methodOptions[0].text()).toBe('Tiền mặt');
        expect(checkoutWrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeUndefined();

        // If shortfall > 0 offline, credit checkbox is hidden and submit is disabled
        await checkoutWrapper.setProps({
            payments: [{ id: 1, method: 'cash', amount: 100000 }],
        });
        expect(checkoutWrapper.find('.pos-credit-option__checkbox').exists()).toBe(false);
        expect(checkoutWrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeDefined();

        // Offline PaymentSuccess view displays "Đã lưu đơn ngoại tuyến", change, and temporary print button
        const successWrapper = mount(PaymentSuccess, {
            props: {
                sale: {
                    is_offline: true,
                    reference: 'OFF-ND11111111',
                    customer_name: 'Khách lẻ',
                    total: 180000,
                    paid: 200000,
                    change: 20000,
                    due: 0,
                },
                defaultPaperSize: 'k80',
            },
        });

        expect(successWrapper.text()).toContain('Đã lưu đơn ngoại tuyến');
        expect(successWrapper.text()).toContain('20.000 ₫');
        expect(successWrapper.text()).toContain('In phiếu tạm (K80)');
    });

    it('queues offline orders with client_uuid and submits them strictly sequentially one by one when online', async () => {
        const timeline = [];
        const submitCheckout = vi.fn(async (payload) => {
            timeline.push(`start:${payload.client_uuid}`);
            await new Promise((resolve) => setTimeout(resolve, 15));
            timeline.push(`end:${payload.client_uuid}`);
            return {
                sale_id: Math.floor(Math.random() * 1000) + 1,
                reference: `SL-${payload.client_uuid.slice(0, 4)}`,
                total: payload.client_expected_total,
                price_changed: false,
                price_delta: 0,
            };
        });

        const queue = useOfflineQueue({
            initialOnline: false,
            submitCheckout,
        });

        const uuids = [
            'aaaaaaaa-0001-4000-8000-000000000001',
            'bbbbbbbb-0002-4000-8000-000000000002',
            'cccccccc-0003-4000-8000-000000000003',
        ];

        for (let i = 0; i < uuids.length; i += 1) {
            await queue.queueOfflineSale({
                payload: {
                    client_uuid: uuids[i],
                    client_expected_total: (i + 1) * 50000,
                    payments: [{ method: 'cash', amount: (i + 1) * 50000 }],
                    items: [{ product_id: 10 + i, quantity: 1 }],
                },
                summary: {
                    total: (i + 1) * 50000,
                    quantity: 1,
                    customer_name: 'Khách lẻ',
                },
            });
        }

        expect(queue.pendingCount.value).toBe(3);

        // Bring online and run sequential sync
        queue.isOnline.value = true;
        const result = await queue.syncOfflineOrders();

        expect(result).toEqual({ synced: 3, remaining: 0, pausedByAuth: false });
        expect(queue.pendingCount.value).toBe(0);
        expect(await getOfflineOrders()).toHaveLength(0);

        // Verify strictly sequential execution (each order finished before the next started)
        expect(timeline).toEqual([
            `start:${uuids[0]}`,
            `end:${uuids[0]}`,
            `start:${uuids[1]}`,
            `end:${uuids[1]}`,
            `start:${uuids[2]}`,
            `end:${uuids[2]}`,
        ]);
    });

    it('automatically refreshes CSRF token via /app/pos/csrf-token on HTTP 419 and retries the order', async () => {
        setCsrfToken('expired-csrf-token');
        let attempt = 0;

        const submitCheckout = vi.fn(async (payload) => {
            attempt += 1;
            if (attempt === 1) {
                const csrfErr = new Error('CSRF token mismatch');
                csrfErr.response = { status: 419, data: { message: 'CSRF token mismatch.' } };
                throw csrfErr;
            }
            expect(getCsrfToken()).toBe('fresh-csrf-token-2026');
            return {
                sale_id: 88,
                reference: 'SL-00088',
                total: payload.client_expected_total,
                price_changed: false,
                price_delta: 0,
            };
        });

        const refreshCsrfToken = vi.fn(async () => 'fresh-csrf-token-2026');

        const queue = useOfflineQueue({
            initialOnline: true,
            submitCheckout,
            refreshCsrfToken,
        });

        await queue.queueOfflineSale({
            payload: {
                client_uuid: 'dddddddd-0004-4000-8000-000000000004',
                client_expected_total: 75000,
                payments: [{ method: 'cash', amount: 100000 }],
                items: [{ product_id: 1, quantity: 3 }],
            },
            summary: { total: 75000, quantity: 3 },
        });

        const outcome = await queue.syncOfflineOrders();
        expect(refreshCsrfToken).toHaveBeenCalledTimes(1);
        expect(submitCheckout).toHaveBeenCalledTimes(2);
        expect(getCsrfToken()).toBe('fresh-csrf-token-2026');
        expect(outcome).toEqual({ synced: 1, remaining: 0, pausedByAuth: false });
    });

    it('stops sync immediately on HTTP 401 session expiry, preserves all orders in IndexedDB, and displays Vietnamese login warning', async () => {
        const submitCheckout = vi.fn(async () => {
            const authErr = new Error('Unauthenticated');
            authErr.response = { status: 401, data: { message: 'Unauthenticated.' } };
            throw authErr;
        });

        const onSessionExpired = vi.fn();
        const queue = useOfflineQueue({
            initialOnline: true,
            submitCheckout,
            onSessionExpired,
        });

        await queue.queueOfflineSale({
            payload: {
                client_uuid: 'eeeeeeee-0005-4000-8000-000000000005',
                client_expected_total: 60000,
                payments: [{ method: 'cash', amount: 60000 }],
                items: [{ product_id: 1, quantity: 1 }],
            },
            summary: { total: 60000, quantity: 1 },
        });
        await queue.queueOfflineSale({
            payload: {
                client_uuid: 'ffffffff-0006-4000-8000-000000000006',
                client_expected_total: 90000,
                payments: [{ method: 'cash', amount: 100000 }],
                items: [{ product_id: 2, quantity: 2 }],
            },
            summary: { total: 90000, quantity: 2 },
        });

        const outcome = await queue.syncOfflineOrders();

        // Stopped on first order; second order never attempted; ZERO data loss in IndexedDB
        expect(submitCheckout).toHaveBeenCalledTimes(1);
        expect(outcome).toEqual({ synced: 0, remaining: 2, pausedByAuth: true });
        expect(queue.sessionExpired.value).toBe(true);
        expect(queue.sessionExpiredMessage.value).toBe(OFFLINE_SESSION_EXPIRED_MESSAGE);
        expect(onSessionExpired).toHaveBeenCalledWith(OFFLINE_SESSION_EXPIRED_MESSAGE);

        const persisted = await getOfflineOrders();
        expect(persisted).toHaveLength(2);
        expect(persisted.every((o) => o.status === 'pending')).toBe(true);

        const modalWrapper = mount(OfflineQueueModal, {
            props: {
                open: true,
                isOffline: false,
                isSyncing: false,
                orders: queue.queuedOrders.value,
                sessionExpired: queue.sessionExpired.value,
                sessionExpiredMessage: queue.sessionExpiredMessage.value,
            },
        });
        expect(
            modalWrapper.get('[data-testid="pos-offline-session-expired-alert"]').text()
        ).toContain('vui lòng đăng nhập lại để tiếp tục đồng bộ');
    });

    it('notifies cashier of price deltas on synced orders and holds underpaid price-increased orders for cashier confirmation', async () => {
        const uuidSyncedDelta = '12121212-0007-4000-8000-000000000007';
        const uuidShortfall = '34343434-0008-4000-8000-000000000008';

        const submitCheckout = vi.fn(async (payload) => {
            if (payload.client_uuid === uuidSyncedDelta) {
                // Server price dropped from 100,000 to 88,000
                return {
                    sale_id: 101,
                    reference: 'SL-00101',
                    total: 88000,
                    client_expected_total: 100000,
                    price_changed: true,
                    price_delta: -12000,
                };
            }

            // For uuidShortfall: server price rose to 130,000; if paid < 130,000 reject with 422 metadata
            const cashPaid = payload.payments?.[0]?.amount ?? 0;
            if (cashPaid < 130000) {
                const err = new Error('Price increased');
                err.response = {
                    status: 422,
                    data: {
                        message:
                            'Giá sản phẩm đã tăng khi đồng bộ ngoại tuyến: tổng cần thu 130.000 ₫ nhưng tiền mặt khách đưa lúc bán là 100.000 ₫.',
                        errors: { paid_amount: ['Thiếu 30.000 ₫'] },
                        price_changed: true,
                        client_expected_total: 100000,
                        server_total: 130000,
                        price_delta: 30000,
                    },
                };
                throw err;
            }

            return {
                sale_id: 102,
                reference: 'SL-00102',
                total: 130000,
                client_expected_total: 130000,
                price_changed: false,
                price_delta: 0,
            };
        });

        const onPriceChanged = vi.fn();
        const onOrderNeedsAttention = vi.fn();

        const queue = useOfflineQueue({
            initialOnline: true,
            submitCheckout,
            onPriceChanged,
            onOrderNeedsAttention,
        });

        await queue.queueOfflineSale({
            payload: {
                client_uuid: uuidSyncedDelta,
                client_expected_total: 100000,
                payments: [{ method: 'cash', amount: 100000 }],
                items: [{ product_id: 1, quantity: 2 }],
            },
            summary: { total: 100000, quantity: 2 },
        });
        await queue.queueOfflineSale({
            payload: {
                client_uuid: uuidShortfall,
                client_expected_total: 100000,
                payments: [{ method: 'cash', amount: 100000 }],
                items: [{ product_id: 2, quantity: 2 }],
            },
            summary: { total: 100000, quantity: 2 },
        });

        const firstRun = await queue.syncOfflineOrders();
        expect(firstRun).toEqual({ synced: 1, remaining: 1, pausedByAuth: false });

        // First order triggered price-discrepancy notice (-12.000 ₫)
        expect(onPriceChanged).toHaveBeenCalledTimes(1);
        expect(queue.priceDiscrepancyAlerts.value).toHaveLength(1);
        expect(queue.priceDiscrepancyAlerts.value[0]).toMatchObject({
            reference: 'SL-00101',
            client_expected_total: 100000,
            actual_total: 88000,
            price_delta: -12000,
        });

        // Second order was retained in IndexedDB as 'needs_attention' with server_total = 130000
        expect(onOrderNeedsAttention).toHaveBeenCalledTimes(1);
        expect(queue.queuedOrders.value).toHaveLength(1);
        expect(queue.queuedOrders.value[0]).toMatchObject({
            client_uuid: uuidShortfall,
            status: 'needs_attention',
            price_changed: true,
            server_total: 130000,
            price_delta: 30000,
        });

        // Cashier confirms collecting adjusted 130.000 ₫ in OfflineQueueModal -> sync completes!
        const modal = mount(OfflineQueueModal, {
            props: {
                open: true,
                isOffline: false,
                isSyncing: false,
                orders: queue.queuedOrders.value,
                priceAlerts: queue.priceDiscrepancyAlerts.value,
            },
        });
        expect(modal.get('[data-testid="pos-offline-price-alert"]').text()).toContain('-12.000 ₫');
        expect(modal.get('[data-testid="pos-offline-order-conflict"]').text()).toContain('130.000 ₫');

        await queue.confirmAdjustedTotalAndSync(uuidShortfall);
        expect(queue.pendingCount.value).toBe(0);
    });

    it('enforces strict non-caching of HTML/CSRF pages in Service Worker configuration', () => {
        const swPath = path.resolve(process.cwd(), 'public/build/sw.js');
        expect(fs.existsSync(swPath)).toBe(true);

        const swContent = fs.readFileSync(swPath, 'utf8');
        // Must NOT register a navigation fallback (createHandlerBoundToURL('index.html')) nor precache .html/.php.
        // (The inlined Workbox runtime still *defines* the method, so only a call with a URL literal is forbidden.)
        expect(swContent).not.toMatch(/createHandlerBoundToURL\(\s*["'`]/);
        // The inlined runtime contains "index.html"/".html" defaults of PrecacheRoute, so check the manifest entries.
        const precacheUrls = [...swContent.matchAll(/\{url:"([^"]+)",revision:/g)].map((m) => m[1]);
        expect(precacheUrls.length).toBeGreaterThan(0);
        for (const url of precacheUrls) {
            expect(url).not.toMatch(/\.(html|php)(\?|$)/);
        }
        // Navigate / document requests are explicitly routed (to NetworkOnly, see vite.config.js)
        expect(swContent).toContain('"navigate"');

        const viteConfig = fs.readFileSync(path.resolve(process.cwd(), 'vite.config.js'), 'utf8');
        expect(viteConfig).toContain('navigateFallback: null');
        expect(viteConfig).toMatch(/request\.mode === 'navigate'[\s\S]{0,120}handler: 'NetworkOnly'/);
    });

    it('publishes a self-contained root-scoped service worker with absolute precache URLs (M6)', () => {
        const rootSw = path.resolve(process.cwd(), 'public/sw.js');
        const buildSw = path.resolve(process.cwd(), 'public/build/sw.js');
        expect(fs.existsSync(rootSw)).toBe(true);

        const content = fs.readFileSync(rootSw, 'utf8');
        expect(content).toBe(fs.readFileSync(buildSw, 'utf8'));
        // No relative importScripts/define of a separate workbox-*.js chunk
        expect(content).not.toMatch(/workbox-[0-9a-f]+["']/);

        const precacheUrls = [...content.matchAll(/\{url:"([^"]+)",revision:/g)].map((m) => m[1]);
        expect(precacheUrls.length).toBeGreaterThan(0);
        for (const url of precacheUrls) {
            expect(url.startsWith('/build/')).toBe(true);
        }

        const appJs = fs.readFileSync(path.resolve(process.cwd(), 'resources/js/app.js'), 'utf8');
        expect(appJs).toContain("register('/sw.js', { scope: '/' })");
    });
});
