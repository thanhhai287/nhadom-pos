import 'fake-indexeddb/auto';
import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { normalizeCatalogVariant, posHttp, POS_HTTP_TIMEOUT_MS, probePosServer } from '../api';
import OfflineQueueModal from '../components/OfflineQueueModal.vue';
import {
    clearCatalogCache,
    enqueueOfflineOrder,
    getOfflineOrders,
    loadCatalogFromIndexedDb,
    resetPosIndexedDb,
    saveCatalogToIndexedDb,
} from '../offline/posDb';
import {
    OFFLINE_FOREIGN_ORDER_MESSAGE,
    formatIsoWithOffset,
    useOfflineQueue,
} from '../offline/useOfflineQueue';

const ISO_WITH_OFFSET = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/;

function cashSale(uuid, total = 50000) {
    return {
        payload: {
            client_uuid: uuid,
            client_expected_total: total,
            payments: [{ method: 'cash', amount: total }],
            items: [{ product_id: 1, quantity: 1 }],
        },
        summary: { total, quantity: 1 },
    };
}

function okResponse(payload) {
    return {
        sale_id: 1,
        reference: `SL-${payload.client_uuid.slice(0, 4)}`,
        total: payload.client_expected_total,
        price_changed: false,
        price_delta: 0,
    };
}

describe('Review fixes — offline POS (recovery, per-user queue, retry, sync lock)', () => {
    beforeEach(async () => {
        window.localStorage.clear();
        await resetPosIndexedDb();
    });

    afterEach(async () => {
        await resetPosIndexedDb();
        vi.restoreAllMocks();
    });

    it('POS http client has a timeout and the catalog no longer carries variant cost', () => {
        expect(posHttp.defaults.timeout).toBe(POS_HTTP_TIMEOUT_MS);
        expect(POS_HTTP_TIMEOUT_MS).toBe(15000);

        const variant = normalizeCatalogVariant({ id: 1, sku: 'A', price: 1000, effective_price: 900, cost: 500 });
        expect(variant).not.toHaveProperty('cost');
        expect(variant.price).toBe(1000);
    });

    it('probe treats any server answer below 500 (even 401) as reachable, network errors/5xx as offline', async () => {
        const getSpy = vi.spyOn(posHttp, 'get');

        getSpy.mockResolvedValueOnce({ data: { csrf_token: 'probe-token' } });
        expect(await probePosServer('/app/pos/csrf-token')).toBe(true);

        getSpy.mockRejectedValueOnce(Object.assign(new Error('401'), { response: { status: 401 } }));
        expect(await probePosServer()).toBe(true);

        getSpy.mockRejectedValueOnce(Object.assign(new Error('timeout of 5000ms exceeded'), { code: 'ECONNABORTED' }));
        expect(await probePosServer()).toBe(false);

        getSpy.mockRejectedValueOnce(Object.assign(new Error('502'), { response: { status: 502 } }));
        expect(await probePosServer()).toBe(false);
    });

    it('upgrading the IndexedDB from v1 wipes the cached catalog (old cost data) but keeps queued orders', async () => {
        await resetPosIndexedDb();
        await new Promise((resolve, reject) => {
            const req = indexedDB.open('nhadom_pos_offline_db', 1);
            req.onupgradeneeded = () => {
                const db = req.result;
                db.createObjectStore('products', { keyPath: 'id' }).put({
                    id: 1,
                    product_name: 'Cũ',
                    variants: [{ id: 9, cost: 12345 }],
                });
                db.createObjectStore('categories', { keyPath: 'id' }).put({ id: 1, category_name: 'A' });
                db.createObjectStore('catalog_meta', { keyPath: 'key' }).put({ key: 'updated_at', value: '2026-01-01' });
                const orders = db.createObjectStore('offline_orders', { keyPath: 'client_uuid' });
                orders.createIndex('by_created_at', 'created_at', { unique: false });
                orders.put({ client_uuid: 'keep-me', created_at: '2026-01-01T00:00:00Z', status: 'pending' });
            };
            req.onsuccess = () => {
                req.result.close();
                resolve();
            };
            req.onerror = () => reject(req.error);
        });

        const catalog = await loadCatalogFromIndexedDb();
        expect(catalog.hasCachedCatalog).toBe(false);
        expect(catalog.products).toEqual([]);

        const orders = await getOfflineOrders();
        expect(orders.map((o) => o.client_uuid)).toEqual(['keep-me']);
    });

    it('scopes the cached catalog per user and clearCatalogCache keeps unsynced orders', async () => {
        await saveCatalogToIndexedDb({ products: [{ id: 1, product_name: 'A' }], ownerUserId: 5 });
        expect((await loadCatalogFromIndexedDb({ ownerUserId: 7 })).hasCachedCatalog).toBe(false);
        expect((await loadCatalogFromIndexedDb({ ownerUserId: 5 })).hasCachedCatalog).toBe(true);

        await enqueueOfflineOrder({ client_uuid: 'order-1', client_expected_total: 1000 });
        await clearCatalogCache();

        expect((await loadCatalogFromIndexedDb({ ownerUserId: 5 })).hasCachedCatalog).toBe(false);
        expect(await getOfflineOrders()).toHaveLength(1);
    });

    it('records offline_sold_at (ISO-8601 with offset) and the owner user, but never sends a user id', async () => {
        expect(formatIsoWithOffset(new Date('2026-12-08T02:15:00Z'))).toMatch(ISO_WITH_OFFSET);

        const submitCheckout = vi.fn(async (payload) => okResponse(payload));
        const queue = useOfflineQueue({ initialOnline: false, submitCheckout, currentUserId: 42 });

        const before = Date.now();
        await queue.queueOfflineSale(cashSale('aaaaaaaa-1111-4000-8000-000000000001'));
        const [record] = await getOfflineOrders();
        expect(record.user_id).toBe('42');
        expect(record.payload.offline_sold_at).toMatch(ISO_WITH_OFFSET);
        expect(record.payload).not.toHaveProperty('user_id');
        expect(Math.abs(Date.parse(record.payload.offline_sold_at) - before)).toBeLessThan(5000);

        queue.isOnline.value = true;
        await queue.syncOfflineOrders();
        const sent = submitCheckout.mock.calls[0][0];
        expect(sent.offline_sold_at).toBe(record.payload.offline_sold_at);
        expect(sent.is_offline_sync).toBe(true);
        expect(sent).not.toHaveProperty('user_id');
    });

    it('adds offline_sold_at from created_at for orders queued before the fix', async () => {
        await enqueueOfflineOrder({
            client_uuid: 'legacy-0000-4000-8000-000000000001',
            client_expected_total: 1000,
            created_at: '2026-12-01T03:00:00.000Z',
            payload: {
                client_uuid: 'legacy-0000-4000-8000-000000000001',
                client_expected_total: 1000,
                is_offline_sync: true,
                payments: [{ method: 'cash', amount: 1000 }],
                items: [{ product_id: 1, quantity: 1 }],
            },
        });

        const submitCheckout = vi.fn(async (payload) => okResponse(payload));
        const queue = useOfflineQueue({ initialOnline: true, submitCheckout, currentUserId: 3 });
        await queue.syncOfflineOrders();

        const sent = submitCheckout.mock.calls[0][0];
        expect(sent.offline_sold_at).toMatch(ISO_WITH_OFFSET);
        expect(Date.parse(sent.offline_sold_at)).toBe(Date.parse('2026-12-01T03:00:00.000Z'));
    });

    it('only syncs the logged-in user\'s orders; other users\' orders stay queued and are flagged', async () => {
        const submitCheckout = vi.fn(async (payload) => okResponse(payload));
        const cashierA = useOfflineQueue({ initialOnline: false, submitCheckout, currentUserId: 1 });
        const cashierB = useOfflineQueue({ initialOnline: false, submitCheckout, currentUserId: 2 });

        await cashierA.queueOfflineSale(cashSale('aaaaaaaa-0000-4000-8000-00000000000a'));
        await cashierB.queueOfflineSale(cashSale('bbbbbbbb-0000-4000-8000-00000000000b'));

        cashierB.isOnline.value = true;
        const result = await cashierB.syncOfflineOrders();

        expect(submitCheckout).toHaveBeenCalledTimes(1);
        expect(submitCheckout.mock.calls[0][0].client_uuid).toBe('bbbbbbbb-0000-4000-8000-00000000000b');
        expect(result.synced).toBe(1);
        expect(result.remaining).toBe(1);
        expect(cashierB.foreignOrdersCount.value).toBe(1);

        await expect(
            cashierB.discardQueuedOrder('aaaaaaaa-0000-4000-8000-00000000000a')
        ).rejects.toThrow(OFFLINE_FOREIGN_ORDER_MESSAGE);
        expect(await getOfflineOrders()).toHaveLength(1);

        const modal = mount(OfflineQueueModal, {
            props: { open: true, orders: cashierB.queuedOrders.value, currentUserId: 2 },
        });
        expect(modal.get('[data-testid="pos-offline-order-foreign"]').text()).toContain(
            'Đơn của nhân viên khác — cần đăng nhập đúng tài khoản để đồng bộ'
        );
    });

    it('leaves offline mode via the reconnect probe (interval + online event) and then syncs', async () => {
        const submitCheckout = vi.fn(async (payload) => okResponse(payload));
        let serverUp = false;
        const probe = vi.fn(async () => serverUp);
        const onReconnected = vi.fn();
        const queue = useOfflineQueue({
            initialOnline: true,
            submitCheckout,
            probe,
            probeIntervalMs: 10,
            onReconnected,
        });
        const detach = queue.attachNetworkListeners();

        await queue.queueOfflineSale(cashSale('cccccccc-0000-4000-8000-00000000000c'));
        queue.setOnlineState(false);
        expect(queue.isOffline.value).toBe(true);

        await vi.waitFor(() => expect(probe.mock.calls.length).toBeGreaterThanOrEqual(2));
        expect(queue.isOffline.value).toBe(true);

        serverUp = true;
        await vi.waitFor(() => expect(queue.isOnline.value).toBe(true));
        expect(onReconnected).toHaveBeenCalledTimes(1);
        await vi.waitFor(() => expect(submitCheckout).toHaveBeenCalledTimes(1));
        await vi.waitFor(() => expect(queue.pendingCount.value).toBe(0));

        // A browser "online" event alone does not flip the state: the server must answer.
        serverUp = false;
        queue.setOnlineState(false);
        window.dispatchEvent(new Event('online'));
        await new Promise((resolve) => setTimeout(resolve, 30));
        expect(queue.isOffline.value).toBe(true);

        detach();
        const callsAfterDetach = probe.mock.calls.length;
        await new Promise((resolve) => setTimeout(resolve, 40));
        expect(probe.mock.calls.length).toBe(callsAfterDetach);
    });

    it('a network failure while syncing flips to offline and starts probing', async () => {
        const submitCheckout = vi.fn(async () => {
            throw Object.assign(new Error('Network Error'), { code: 'ERR_NETWORK' });
        });
        const probe = vi.fn(async () => false);
        const queue = useOfflineQueue({ initialOnline: true, submitCheckout, probe, probeIntervalMs: 10 });
        const detach = queue.attachNetworkListeners();

        await queue.queueOfflineSale(cashSale('dddddddd-0000-4000-8000-00000000000d'));
        await queue.syncOfflineOrders();

        expect(queue.isOffline.value).toBe(true);
        await vi.waitFor(() => expect(probe).toHaveBeenCalled());
        expect((await getOfflineOrders())[0].status).toBe('pending');
        detach();
    });

    it('retries a needs_attention order with the same client_uuid and payload', async () => {
        const uuid = 'eeeeeeee-0000-4000-8000-00000000000e';
        let attempt = 0;
        const submitCheckout = vi.fn(async (payload) => {
            attempt += 1;
            if (attempt === 1) {
                throw Object.assign(new Error('Server error'), {
                    response: { status: 500, data: { message: 'Lỗi máy chủ tạm thời.' } },
                });
            }
            return okResponse(payload);
        });
        const queue = useOfflineQueue({ initialOnline: true, submitCheckout });

        await queue.queueOfflineSale(cashSale(uuid));
        await queue.syncOfflineOrders();
        expect(queue.queuedOrders.value[0].status).toBe('needs_attention');

        // A normal sync skips orders needing attention
        await queue.syncOfflineOrders();
        expect(submitCheckout).toHaveBeenCalledTimes(1);

        const result = await queue.retryQueuedOrder(uuid);
        expect(result.synced).toBe(1);
        expect(submitCheckout).toHaveBeenCalledTimes(2);
        expect(submitCheckout.mock.calls[1][0].client_uuid).toBe(uuid);
        expect(submitCheckout.mock.calls[1][0]).toEqual(submitCheckout.mock.calls[0][0]);
        expect(queue.pendingCount.value).toBe(0);
    });

    it('never runs two sync loops at once (each queued order is submitted exactly once)', async () => {
        const submitCheckout = vi.fn(async (payload) => {
            await new Promise((resolve) => setTimeout(resolve, 10));
            return okResponse(payload);
        });
        const queue = useOfflineQueue({ initialOnline: false, submitCheckout });
        await queue.queueOfflineSale(cashSale('f0000000-0000-4000-8000-000000000001'));
        await queue.queueOfflineSale(cashSale('f0000000-0000-4000-8000-000000000002'));

        queue.isOnline.value = true;
        const [first, second] = await Promise.all([queue.syncOfflineOrders(), queue.syncOfflineOrders()]);

        expect(submitCheckout).toHaveBeenCalledTimes(2);
        expect(first).toEqual(second);
        expect(first.synced).toBe(2);
    });

    it('OfflineQueueModal offers retry and asks for confirmation before discarding', async () => {
        const order = {
            client_uuid: 'abc',
            temp_reference: 'OFF-1',
            status: 'needs_attention',
            last_error: 'Lỗi',
            server_total: null,
            user_id: '9',
        };
        const wrapper = mount(OfflineQueueModal, {
            props: { open: true, orders: [order], currentUserId: 9 },
        });

        await wrapper.get('[data-testid="pos-offline-retry"]').trigger('click');
        expect(wrapper.emitted('retry-order')[0]).toEqual(['abc']);

        await wrapper.get('[data-testid="pos-offline-discard"]').trigger('click');
        expect(wrapper.emitted('discard-order')).toBeFalsy();
        expect(wrapper.text()).toContain('Xóa sẽ mất vĩnh viễn');

        await wrapper.get('[data-testid="pos-offline-discard-cancel"]').trigger('click');
        expect(wrapper.find('[data-testid="pos-offline-discard-confirm"]').exists()).toBe(false);

        await wrapper.get('[data-testid="pos-offline-discard"]').trigger('click');
        await wrapper.get('[data-testid="pos-offline-discard-confirm"]').trigger('click');
        expect(wrapper.emitted('discard-order')[0]).toEqual(['abc']);
    });
});
