import { computed, ref } from 'vue';
import {
    extractApiError,
    fetchPosCsrfToken,
    probePosServer,
    setCsrfToken,
    submitPosCheckout,
} from '../api';
import { makePaymentRefFromUuid } from '../composables/useVietQr';
import {
    enqueueOfflineOrder,
    getOfflineOrders,
    removeOfflineOrder,
    updateOfflineOrder,
} from './posDb';

export const OFFLINE_CASH_ONLY_MESSAGE = 'Đang ngoại tuyến: chỉ hỗ trợ thanh toán Tiền mặt';
export const OFFLINE_SESSION_EXPIRED_MESSAGE =
    'Phiên đăng nhập đã hết hạn. Toàn bộ đơn ngoại tuyến vẫn được giữ an toàn trên thiết bị — vui lòng đăng nhập lại để tiếp tục đồng bộ.';

export const OFFLINE_FOREIGN_ORDER_MESSAGE =
    'Đơn của nhân viên khác — cần đăng nhập đúng tài khoản để đồng bộ';
export const OFFLINE_PROBE_INTERVAL_MS = 15000;
const OFFLINE_SYNC_LOCK_NAME = 'nhadom-pos-offline-sync';

/**
 * ISO-8601 timestamp WITH the device's timezone offset, e.g. 2026-12-08T09:15:00+07:00.
 */
export function formatIsoWithOffset(input = new Date()) {
    const date = input instanceof Date ? input : new Date(input);
    if (Number.isNaN(date.getTime())) {
        return null;
    }

    const pad = (value) => String(Math.abs(Math.trunc(value))).padStart(2, '0');
    const offsetMinutes = -date.getTimezoneOffset();
    const sign = offsetMinutes >= 0 ? '+' : '-';

    return (
        `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}` +
        `T${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}` +
        `${sign}${pad(offsetMinutes / 60)}:${pad(offsetMinutes % 60)}`
    );
}

export function normalizeQueueUserId(value) {
    if (value === null || value === undefined || value === '' || value === 0 || value === '0') {
        return null;
    }
    return String(value);
}

/**
 * Orders queued before per-user scoping existed carry no user_id: any logged-in user may sync them.
 */
export function isOfflineOrderOwnedBy(order, userId) {
    const current = normalizeQueueUserId(userId);
    if (current === null) {
        return true;
    }
    const owner = normalizeQueueUserId(order ? order.user_id : null);
    return owner === null || owner === current;
}

function buildSyncPayload(order) {
    const payload = { ...(order && order.payload ? order.payload : {}) };
    // The server books the sale for the authenticated user; never send a user id from the device.
    delete payload.user_id;
    payload.is_offline_sync = true;
    if (!payload.offline_sold_at) {
        const fallback = formatIsoWithOffset(order?.sold_at || order?.created_at || new Date());
        if (fallback) {
            payload.offline_sold_at = fallback;
        }
    }
    return payload;
}

async function runWithCrossTabLock(task) {
    const locks = typeof navigator !== 'undefined' && navigator ? navigator.locks : null;
    if (!locks || typeof locks.request !== 'function') {
        return task();
    }

    let ran = false;
    const result = await locks.request(OFFLINE_SYNC_LOCK_NAME, { ifAvailable: true }, async (lock) => {
        if (!lock) {
            return null;
        }
        ran = true;
        return task();
    });

    return ran ? result : null;
}

export function validateOfflineCheckout({ payments = [], shortfall = 0 } = {}) {
    if (!Array.isArray(payments) || payments.length === 0) {
        return {
            valid: false,
            message: OFFLINE_CASH_ONLY_MESSAGE,
        };
    }

    const hasNonCash = payments.some((entry) => (entry?.method || 'cash') !== 'cash');
    if (hasNonCash) {
        return {
            valid: false,
            message: OFFLINE_CASH_ONLY_MESSAGE,
        };
    }

    if (Number(shortfall) > 0) {
        return {
            valid: false,
            message: `${OFFLINE_CASH_ONLY_MESSAGE} (không hỗ trợ bán ghi nợ khi mất mạng).`,
        };
    }

    return {
        valid: true,
        message: '',
    };
}

export function useOfflineQueue(options = {}) {
    const getCheckoutUrl = () =>
        (typeof options.checkoutUrl === 'function' ? options.checkoutUrl() : options.checkoutUrl) ||
        '/app/pos/checkout';
    const getCsrfTokenUrl = () =>
        (typeof options.csrfTokenUrl === 'function' ? options.csrfTokenUrl() : options.csrfTokenUrl) ||
        '/app/pos/csrf-token';

    const submitFn = options.submitCheckout || submitPosCheckout;
    const refreshCsrfFn = options.refreshCsrfToken || fetchPosCsrfToken;
    const probeFn = options.probe || (() => probePosServer(getCsrfTokenUrl()));
    const probeIntervalMs =
        Number(options.probeIntervalMs) > 0 ? Number(options.probeIntervalMs) : OFFLINE_PROBE_INTERVAL_MS;
    const resolveUserId = () =>
        normalizeQueueUserId(
            typeof options.currentUserId === 'function' ? options.currentUserId() : options.currentUserId
        );

    const initialOnline =
        typeof options.initialOnline === 'boolean'
            ? options.initialOnline
            : typeof navigator !== 'undefined'
              ? navigator.onLine !== false
              : true;

    const isOnline = ref(initialOnline);
    const isOffline = computed(() => !isOnline.value);
    const queuedOrders = ref([]);
    const isSyncing = ref(false);
    const sessionExpired = ref(false);
    const sessionExpiredMessage = ref('');
    const priceDiscrepancyAlerts = ref([]);
    let nextAlertId = 1;

    const pendingCount = computed(() => queuedOrders.value.length);
    const needsAttentionCount = computed(
        () => queuedOrders.value.filter((entry) => entry.status === 'needs_attention').length
    );
    const foreignOrdersCount = computed(
        () => queuedOrders.value.filter((entry) => !isOfflineOrderOwnedBy(entry, resolveUserId())).length
    );

    function isOrderOwnedByCurrentUser(order) {
        return isOfflineOrderOwnedBy(order, resolveUserId());
    }

    let activeSyncPromise = null;
    let probeTimer = null;
    let probeEnabled = false;
    let probeInFlight = null;

    async function refreshQueue() {
        queuedOrders.value = await getOfflineOrders();
        return queuedOrders.value;
    }

    async function queueOfflineSale({ payload, summary = {} }) {
        const payments = Array.isArray(payload?.payments)
            ? payload.payments
            : [
                  {
                      method: payload?.payment_method || 'cash',
                      amount: Number(payload?.paid_amount) || 0,
                  },
              ];

        const expectedTotal = Math.max(
            0,
            Math.round(Number(payload?.client_expected_total ?? summary?.total) || 0)
        );
        const cashPaid = payments
            .filter((entry) => entry.method === 'cash')
            .reduce((sum, entry) => sum + Math.max(0, Math.round(Number(entry.amount) || 0)), 0);
        const shortfall = Math.max(0, expectedTotal - cashPaid);

        const check = validateOfflineCheckout({ payments, shortfall });
        if (!check.valid) {
            throw new Error(check.message);
        }

        const clientUuid = String(payload?.client_uuid || '').trim();
        if (!clientUuid) {
            throw new Error('Đơn ngoại tuyến thiếu mã định danh client_uuid.');
        }

        const tempReference =
            summary.reference || `OFF-${makePaymentRefFromUuid(clientUuid) || clientUuid.slice(0, 8).toUpperCase()}`;

        const soldAtIso =
            formatIsoWithOffset(summary.sold_at ? new Date(summary.sold_at) : new Date()) ||
            formatIsoWithOffset(new Date());

        const enrichedPayload = {
            ...payload,
            client_uuid: clientUuid,
            client_expected_total: expectedTotal,
            is_offline_sync: true,
            offline_sold_at: soldAtIso,
            payments: [
                {
                    method: 'cash',
                    amount: cashPaid,
                },
            ],
        };
        delete enrichedPayload.user_id;

        const record = await enqueueOfflineOrder({
            client_uuid: clientUuid,
            user_id: resolveUserId(),
            sold_at: soldAtIso,
            temp_reference: tempReference,
            client_expected_total: expectedTotal,
            paid_amount: cashPaid,
            change_amount: Math.max(0, cashPaid - expectedTotal),
            customer_name: summary.customer_name || 'Khách lẻ',
            quantity: Number(summary.quantity) || 0,
            items: Array.isArray(summary.items) ? summary.items : [],
            payload: enrichedPayload,
            status: 'pending',
            last_error: '',
            price_changed: false,
            server_total: null,
            price_delta: null,
            created_at: summary.created_at || new Date().toISOString(),
        });

        await refreshQueue();
        return record;
    }

    async function sendSingleOrderWithCsrfRetry(order) {
        const checkoutUrl = getCheckoutUrl();
        const csrfUrl = getCsrfTokenUrl();

        const payload = buildSyncPayload(order);

        try {
            const response = await submitFn(payload, checkoutUrl);
            return { ok: true, response };
        } catch (err) {
            const status = err?.response?.status ?? 0;

            if (status === 419) {
                try {
                    const freshToken = await refreshCsrfFn(csrfUrl);
                    if (freshToken) {
                        setCsrfToken(freshToken);
                    }
                } catch (csrfErr) {
                    const csrfStatus = csrfErr?.response?.status ?? 0;
                    if (csrfStatus === 401) {
                        return { ok: false, status: 401, error: csrfErr };
                    }
                    return { ok: false, status: csrfStatus || 419, error: csrfErr };
                }

                try {
                    const retryResponse = await submitFn(payload, checkoutUrl);
                    return { ok: true, response: retryResponse };
                } catch (retryErr) {
                    return {
                        ok: false,
                        status: retryErr?.response?.status ?? 0,
                        error: retryErr,
                    };
                }
            }

            return { ok: false, status, error: err };
        }
    }

    function emptySyncResult() {
        return { synced: 0, remaining: queuedOrders.value.length, pausedByAuth: false };
    }

    /**
     * Only one sync loop may run at a time (per page via `activeSyncPromise`, across POS
     * windows via the Web Locks API when available). A targeted sync requested while another
     * loop is running is chained after it instead of being dropped.
     */
    function syncOfflineOrders(syncOptions = {}) {
        if (activeSyncPromise) {
            if (Array.isArray(syncOptions.onlyClientUuids)) {
                return activeSyncPromise.catch(() => null).then(() => syncOfflineOrders(syncOptions));
            }
            return activeSyncPromise;
        }
        if (isOffline.value) {
            return Promise.resolve(emptySyncResult());
        }

        isSyncing.value = true;
        activeSyncPromise = runWithCrossTabLock(() => runSync(syncOptions))
            .then((result) => result || emptySyncResult())
            .finally(() => {
                isSyncing.value = false;
                activeSyncPromise = null;
            });
        return activeSyncPromise;
    }

    async function runSync({ includeNeedsAttention = false, onlyClientUuids = null } = {}) {
        isSyncing.value = true;
        const allOrders = await refreshQueue();
        const onlySet = Array.isArray(onlyClientUuids) ? new Set(onlyClientUuids.map(String)) : null;
        const userId = resolveUserId();
        const targets = allOrders.filter((entry) => {
            if (onlySet && !onlySet.has(String(entry.client_uuid))) {
                return false;
            }
            if (!isOfflineOrderOwnedBy(entry, userId)) {
                return false;
            }
            return includeNeedsAttention ? true : entry.status !== 'needs_attention';
        });

        if (targets.length === 0) {
            return { synced: 0, remaining: allOrders.length, pausedByAuth: false };
        }

        isSyncing.value = true;
        sessionExpired.value = false;
        sessionExpiredMessage.value = '';

        let syncedCount = 0;
        let pausedByAuth = false;

        try {
            // Strictly sequential FIFO submission: await each order before sending the next
            for (const order of targets) {
                await updateOfflineOrder(order.client_uuid, { status: 'syncing' });
                await refreshQueue();

                const outcome = await sendSingleOrderWithCsrfRetry(order);

                if (outcome.ok) {
                    const response = outcome.response || {};
                    await removeOfflineOrder(order.client_uuid);
                    syncedCount += 1;

                    const expectedTotal = Number(
                        response.client_expected_total ?? order.client_expected_total ?? 0
                    );
                    const actualTotal = Number(response.total ?? expectedTotal);
                    const delta =
                        typeof response.price_delta === 'number'
                            ? response.price_delta
                            : actualTotal - expectedTotal;
                    const hasPriceChanged = Boolean(response.price_changed) || delta !== 0;

                    if (hasPriceChanged) {
                        const alertEntry = {
                            id: nextAlertId++,
                            client_uuid: order.client_uuid,
                            temp_reference: order.temp_reference,
                            reference: response.reference || order.temp_reference,
                            client_expected_total: expectedTotal,
                            actual_total: actualTotal,
                            price_delta: delta,
                            synced_at: new Date().toISOString(),
                        };
                        priceDiscrepancyAlerts.value.unshift(alertEntry);
                        options.onPriceChanged?.(alertEntry, response);
                    }

                    options.onOrderSynced?.(order, response);
                    continue;
                }

                // HTTP 401: Session expired -> STOP loop immediately and keep ALL remaining orders safe in IndexedDB!
                if (outcome.status === 401) {
                    await updateOfflineOrder(order.client_uuid, {
                        status: 'pending',
                    });
                    pausedByAuth = true;
                    sessionExpired.value = true;
                    sessionExpiredMessage.value = OFFLINE_SESSION_EXPIRED_MESSAGE;
                    options.onSessionExpired?.(OFFLINE_SESSION_EXPIRED_MESSAGE);
                    break;
                }

                // Network drop mid-sync -> STOP loop, preserve queue and start the reconnect probe
                if (!outcome.status || outcome.status === 0) {
                    await updateOfflineOrder(order.client_uuid, {
                        status: 'pending',
                    });
                    setOnlineState(false);
                    break;
                }

                // HTTP 422 or business/price conflict -> Keep order in queue marked 'needs_attention' for cashier confirmation
                const errData = outcome.error?.response?.data || {};
                const errorMessage = extractApiError(
                    outcome.error,
                    'Đơn ngoại tuyến cần thu ngân kiểm tra và xác nhận lại.'
                );
                const updatedRecord = await updateOfflineOrder(order.client_uuid, {
                    status: 'needs_attention',
                    last_error: errorMessage,
                    price_changed: Boolean(errData.price_changed),
                    server_total:
                        errData.server_total !== undefined && errData.server_total !== null
                            ? Number(errData.server_total)
                            : null,
                    price_delta:
                        errData.price_delta !== undefined && errData.price_delta !== null
                            ? Number(errData.price_delta)
                            : null,
                });

                options.onOrderNeedsAttention?.(updatedRecord || order, errorMessage);
            }
        } finally {
            await refreshQueue();
        }

        return {
            synced: syncedCount,
            remaining: queuedOrders.value.length,
            pausedByAuth,
        };
    }

    async function confirmAdjustedTotalAndSync(clientUuid) {
        const currentList = await refreshQueue();
        const found = currentList.find((entry) => entry.client_uuid === clientUuid);
        if (!found) {
            return null;
        }
        if (!isOrderOwnedByCurrentUser(found)) {
            throw new Error(OFFLINE_FOREIGN_ORDER_MESSAGE);
        }

        const targetTotal = Math.max(
            0,
            Math.round(Number(found.server_total ?? found.client_expected_total) || 0)
        );
        const updatedPaid = Math.max(Number(found.paid_amount) || 0, targetTotal);

        const nextPayload = {
            ...found.payload,
            client_expected_total: targetTotal,
            payments: [
                {
                    method: 'cash',
                    amount: updatedPaid,
                },
            ],
        };

        await updateOfflineOrder(clientUuid, {
            client_expected_total: targetTotal,
            paid_amount: updatedPaid,
            change_amount: Math.max(0, updatedPaid - targetTotal),
            payload: nextPayload,
            status: 'pending',
            last_error: '',
            price_changed: false,
            server_total: null,
            price_delta: null,
        });

        await refreshQueue();
        if (!isOffline.value) {
            return syncOfflineOrders({ onlyClientUuids: [clientUuid] });
        }
        return null;
    }

    /**
     * Re-submit an order stuck in `needs_attention` with the SAME payload and client_uuid
     * (server-side idempotency guarantees no duplicate sale if it was already recorded).
     */
    async function retryQueuedOrder(clientUuid) {
        const currentList = await refreshQueue();
        const found = currentList.find((entry) => entry.client_uuid === clientUuid);
        if (!found) {
            return null;
        }
        if (!isOrderOwnedByCurrentUser(found)) {
            throw new Error(OFFLINE_FOREIGN_ORDER_MESSAGE);
        }

        await updateOfflineOrder(clientUuid, {
            status: 'pending',
            last_error: '',
        });
        await refreshQueue();

        if (isOffline.value) {
            return null;
        }
        return syncOfflineOrders({ onlyClientUuids: [clientUuid] });
    }

    async function discardQueuedOrder(clientUuid) {
        const currentList = await refreshQueue();
        const found = currentList.find((entry) => entry.client_uuid === clientUuid);
        if (found && !isOrderOwnedByCurrentUser(found)) {
            throw new Error(OFFLINE_FOREIGN_ORDER_MESSAGE);
        }
        await removeOfflineOrder(clientUuid);
        await refreshQueue();
    }

    function dismissPriceAlert(alertId) {
        priceDiscrepancyAlerts.value = priceDiscrepancyAlerts.value.filter(
            (entry) => entry.id !== alertId
        );
    }

    function stopProbeLoop() {
        if (probeTimer !== null) {
            clearInterval(probeTimer);
            probeTimer = null;
        }
    }

    function startProbeLoop() {
        if (!probeEnabled || probeTimer !== null || typeof setInterval !== 'function') {
            return;
        }
        probeTimer = setInterval(() => {
            checkConnectivity();
        }, probeIntervalMs);
    }

    function setOnlineState(online) {
        const next = Boolean(online);
        const wasOffline = !isOnline.value;
        isOnline.value = next;

        if (!next) {
            startProbeLoop();
            return;
        }

        stopProbeLoop();
        if (wasOffline) {
            try {
                options.onReconnected?.();
            } catch (err) {
                // Never let a UI callback block the sync
            }
            syncOfflineOrders().catch(() => {});
        }
    }

    /**
     * Probe the server; when it answers, leave offline mode (which triggers the queue sync).
     */
    function checkConnectivity() {
        if (probeInFlight) {
            return probeInFlight;
        }

        probeInFlight = (async () => {
            let reachable = false;
            try {
                reachable = Boolean(await probeFn());
            } catch (err) {
                reachable = false;
            }
            if (reachable && !isOnline.value) {
                setOnlineState(true);
            }
            return reachable;
        })().finally(() => {
            probeInFlight = null;
        });

        return probeInFlight;
    }

    function handleWindowOnline() {
        // navigator "online" only means a network interface is up; confirm the server answers.
        checkConnectivity();
    }

    function handleWindowOffline() {
        setOnlineState(false);
    }

    function attachNetworkListeners() {
        if (typeof window === 'undefined') {
            return () => {};
        }
        probeEnabled = true;
        window.addEventListener('online', handleWindowOnline);
        window.addEventListener('offline', handleWindowOffline);
        if (!isOnline.value) {
            startProbeLoop();
        }
        return () => {
            probeEnabled = false;
            stopProbeLoop();
            window.removeEventListener('online', handleWindowOnline);
            window.removeEventListener('offline', handleWindowOffline);
        };
    }

    return {
        isOnline,
        isOffline,
        queuedOrders,
        pendingCount,
        needsAttentionCount,
        foreignOrdersCount,
        isOrderOwnedByCurrentUser,
        isSyncing,
        sessionExpired,
        sessionExpiredMessage,
        priceDiscrepancyAlerts,
        refreshQueue,
        queueOfflineSale,
        syncOfflineOrders,
        confirmAdjustedTotalAndSync,
        retryQueuedOrder,
        discardQueuedOrder,
        dismissPriceAlert,
        setOnlineState,
        checkConnectivity,
        attachNetworkListeners,
    };
}
