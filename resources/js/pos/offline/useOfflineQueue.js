import { computed, ref } from 'vue';
import {
    extractApiError,
    fetchPosCsrfToken,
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

        const enrichedPayload = {
            ...payload,
            client_uuid: clientUuid,
            client_expected_total: expectedTotal,
            is_offline_sync: true,
            payments: [
                {
                    method: 'cash',
                    amount: cashPaid,
                },
            ],
        };

        const record = await enqueueOfflineOrder({
            client_uuid: clientUuid,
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

        try {
            const response = await submitFn(order.payload, checkoutUrl);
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
                    const retryResponse = await submitFn(order.payload, checkoutUrl);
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

    async function syncOfflineOrders({ includeNeedsAttention = false } = {}) {
        if (isSyncing.value || isOffline.value) {
            return { synced: 0, remaining: queuedOrders.value.length, pausedByAuth: false };
        }

        const allOrders = await refreshQueue();
        const targets = allOrders.filter((entry) =>
            includeNeedsAttention ? true : entry.status !== 'needs_attention'
        );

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

                // Network drop mid-sync -> STOP loop and preserve queue
                if (!outcome.status || outcome.status === 0) {
                    await updateOfflineOrder(order.client_uuid, {
                        status: 'pending',
                    });
                    isOnline.value = false;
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
            isSyncing.value = false;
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
            return syncOfflineOrders();
        }
        return null;
    }

    async function discardQueuedOrder(clientUuid) {
        await removeOfflineOrder(clientUuid);
        await refreshQueue();
    }

    function dismissPriceAlert(alertId) {
        priceDiscrepancyAlerts.value = priceDiscrepancyAlerts.value.filter(
            (entry) => entry.id !== alertId
        );
    }

    function setOnlineState(online) {
        const next = Boolean(online);
        const wasOffline = !isOnline.value;
        isOnline.value = next;

        if (next && wasOffline) {
            syncOfflineOrders();
        }
    }

    function handleWindowOnline() {
        setOnlineState(true);
    }

    function handleWindowOffline() {
        setOnlineState(false);
    }

    function attachNetworkListeners() {
        if (typeof window === 'undefined') {
            return () => {};
        }
        window.addEventListener('online', handleWindowOnline);
        window.addEventListener('offline', handleWindowOffline);
        return () => {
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
        isSyncing,
        sessionExpired,
        sessionExpiredMessage,
        priceDiscrepancyAlerts,
        refreshQueue,
        queueOfflineSale,
        syncOfflineOrders,
        confirmAdjustedTotalAndSync,
        discardQueuedOrder,
        dismissPriceAlert,
        setOnlineState,
        attachNetworkListeners,
    };
}
