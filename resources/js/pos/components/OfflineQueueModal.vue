<template>
    <div
        v-if="open"
        class="pos-modal-backdrop"
        role="dialog"
        aria-modal="true"
        aria-label="Hàng đợi đơn hàng chờ đồng bộ"
    >
        <div class="pos-modal-drawer pos-offline-queue-drawer">
            <header class="pos-modal-drawer__header">
                <h2 class="pos-modal-drawer__title">
                    <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                    <span>Đơn ngoại tuyến chờ đồng bộ ({{ orders.length }})</span>
                </h2>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-modal-drawer__close"
                    aria-label="Đóng danh sách đơn chờ đồng bộ"
                    @click="emit('close')"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>

            <div class="pos-modal-drawer__body">
                <div class="pos-offline-queue__status-bar">
                    <span
                        class="pos-offline-status-chip"
                        :class="isOffline ? 'is-offline' : 'is-online'"
                    >
                        <i
                            class="bi"
                            :class="isOffline ? 'bi-wifi-off' : 'bi-wifi'"
                            aria-hidden="true"
                        ></i>
                        <span>{{ isOffline ? 'Đang ngoại tuyến' : 'Đã kết nối mạng' }}</span>
                    </span>
                    <span class="pos-offline-queue__hint">
                        Đơn hàng được gửi tuần tự từng đơn lên máy chủ khi có mạng.
                    </span>
                </div>

                <div
                    v-if="sessionExpired && sessionExpiredMessage"
                    class="pos-alert pos-alert--danger pos-offline-auth-alert"
                    role="alert"
                    data-testid="pos-offline-session-expired-alert"
                >
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                    <div class="pos-offline-auth-alert__content">
                        <div>{{ sessionExpiredMessage }}</div>
                        <a
                            href="/login"
                            target="_blank"
                            rel="noopener"
                            class="pos-btn pos-btn--primary pos-offline-auth-alert__btn"
                        >
                            Mở trang đăng nhập
                        </a>
                    </div>
                </div>

                <div
                    v-for="alert in priceAlerts"
                    :key="alert.id"
                    class="pos-alert pos-alert--warning pos-offline-price-alert"
                    role="status"
                    data-testid="pos-offline-price-alert"
                >
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <div class="pos-offline-price-alert__body">
                        <strong>Chênh lệch giá khi đồng bộ đơn {{ alert.reference }}:</strong>
                        <div>
                            Tạm tính lúc bán: <strong>{{ formatPrice(alert.client_expected_total) }}</strong>
                            &rarr; Giá thực tế: <strong>{{ formatPrice(alert.actual_total) }}</strong>
                            (Chênh lệch:
                            <strong>
                                {{ alert.price_delta > 0 ? '+' : '' }}{{ formatPrice(alert.price_delta) }}
                            </strong>)
                        </div>
                    </div>
                    <button
                        type="button"
                        class="pos-btn pos-btn--icon"
                        aria-label="Đóng thông báo chênh lệch giá"
                        @click="emit('dismiss-price-alert', alert.id)"
                    >
                        <i class="bi bi-x" aria-hidden="true"></i>
                    </button>
                </div>

                <div v-if="orders.length === 0" class="pos-offline-queue__empty">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    <p>Tất cả đơn ngoại tuyến đã được đồng bộ hoàn tất.</p>
                </div>

                <div v-else class="pos-offline-queue__list">
                    <div
                        v-for="order in orders"
                        :key="order.client_uuid"
                        class="pos-offline-queue__card"
                        :class="{
                            'is-attention': order.status === 'needs_attention',
                            'is-foreign': !isOwnOrder(order),
                        }"
                        data-testid="pos-offline-order-row"
                    >
                        <div class="pos-offline-queue__card-top">
                            <div>
                                <strong class="pos-offline-queue__ref">{{ order.temp_reference }}</strong>
                                <span class="pos-offline-queue__customer"> — {{ order.customer_name || 'Khách lẻ' }}</span>
                            </div>
                            <span
                                class="pos-offline-queue__badge"
                                :class="`is-${order.status || 'pending'}`"
                            >
                                <template v-if="order.status === 'syncing'">Đang đồng bộ...</template>
                                <template v-else-if="order.status === 'needs_attention'">Cần thu ngân xác nhận</template>
                                <template v-else>Chờ đồng bộ</template>
                            </span>
                        </div>

                        <div class="pos-offline-queue__meta">
                            <span>{{ formatDateTime(order.created_at) }}</span>
                            <span>{{ order.quantity || 0 }} sản phẩm</span>
                            <span>Tạm tính: <strong>{{ formatPrice(order.client_expected_total) }}</strong></span>
                            <span>Tiền mặt thu: <strong>{{ formatPrice(order.paid_amount) }}</strong></span>
                        </div>

                        <div
                            v-if="!isOwnOrder(order)"
                            class="pos-offline-queue__foreign"
                            data-testid="pos-offline-order-foreign"
                        >
                            <i class="bi bi-person-lock" aria-hidden="true"></i>
                            <span>{{ OFFLINE_FOREIGN_ORDER_MESSAGE }}</span>
                        </div>

                        <div
                            v-if="order.status === 'needs_attention'"
                            class="pos-offline-queue__conflict"
                            data-testid="pos-offline-order-conflict"
                        >
                            <div class="pos-offline-queue__conflict-msg">
                                <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                                <span>{{ order.last_error }}</span>
                            </div>
                            <div
                                v-if="order.price_changed && order.server_total !== null"
                                class="pos-offline-queue__conflict-delta"
                            >
                                Tổng mới trên máy chủ: <strong>{{ formatPrice(order.server_total) }}</strong>
                                (Chênh lệch:
                                <strong>
                                    {{ order.price_delta > 0 ? '+' : '' }}{{ formatPrice(order.price_delta) }}
                                </strong>)
                            </div>
                            <div v-if="isOwnOrder(order)" class="pos-offline-queue__conflict-actions">
                                <template v-if="pendingDiscardUuid === order.client_uuid">
                                    <span class="pos-offline-queue__discard-warning" role="alert">
                                        Đơn này chưa được ghi nhận trên máy chủ. Xóa sẽ mất vĩnh viễn — bạn chắc chắn?
                                    </span>
                                    <button
                                        type="button"
                                        class="pos-btn pos-btn--outline-danger"
                                        :disabled="isSyncing"
                                        data-testid="pos-offline-discard-confirm"
                                        @click="confirmDiscard(order.client_uuid)"
                                    >
                                        Xác nhận xóa
                                    </button>
                                    <button
                                        type="button"
                                        class="pos-btn pos-btn--secondary"
                                        data-testid="pos-offline-discard-cancel"
                                        @click="pendingDiscardUuid = null"
                                    >
                                        Hủy
                                    </button>
                                </template>
                                <template v-else>
                                    <button
                                        v-if="order.server_total !== null && order.server_total !== undefined"
                                        type="button"
                                        class="pos-btn pos-btn--primary"
                                        :disabled="isOffline || isSyncing"
                                        data-testid="pos-offline-confirm-adjusted"
                                        @click="emit('confirm-adjusted', order.client_uuid)"
                                    >
                                        Xác nhận đã thu đủ {{ formatPrice(order.server_total) }} &amp; đồng bộ
                                    </button>
                                    <button
                                        type="button"
                                        class="pos-btn pos-btn--outline-accent"
                                        :disabled="isOffline || isSyncing"
                                        data-testid="pos-offline-retry"
                                        @click="emit('retry-order', order.client_uuid)"
                                    >
                                        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                                        Thử đồng bộ lại
                                    </button>
                                    <button
                                        type="button"
                                        class="pos-btn pos-btn--outline-danger"
                                        :disabled="isSyncing"
                                        data-testid="pos-offline-discard"
                                        @click="pendingDiscardUuid = order.client_uuid"
                                    >
                                        Xóa đơn khỏi hàng đợi
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <footer class="pos-modal-drawer__footer">
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary"
                    @click="emit('close')"
                >
                    Đóng
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--primary"
                    data-testid="pos-offline-sync-now"
                    :disabled="isOffline || isSyncing || orders.length === 0"
                    @click="emit('sync-now')"
                >
                    <span
                        v-if="isSyncing"
                        class="spinner-border spinner-border-sm"
                        role="status"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-arrow-repeat" aria-hidden="true"></i>
                    <span>{{ isSyncing ? 'Đang đồng bộ...' : 'Đồng bộ ngay' }}</span>
                </button>
            </footer>
        </div>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import { formatPrice } from '../composables/useMoney';
import {
    OFFLINE_FOREIGN_ORDER_MESSAGE,
    isOfflineOrderOwnedBy,
} from '../offline/useOfflineQueue';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    isOffline: {
        type: Boolean,
        default: false,
    },
    isSyncing: {
        type: Boolean,
        default: false,
    },
    orders: {
        type: Array,
        default: () => [],
    },
    priceAlerts: {
        type: Array,
        default: () => [],
    },
    sessionExpired: {
        type: Boolean,
        default: false,
    },
    sessionExpiredMessage: {
        type: String,
        default: '',
    },
    currentUserId: {
        type: [Number, String],
        default: null,
    },
});

const emit = defineEmits([
    'close',
    'sync-now',
    'confirm-adjusted',
    'discard-order',
    'retry-order',
    'dismiss-price-alert',
]);

const pendingDiscardUuid = ref(null);

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            pendingDiscardUuid.value = null;
        }
    }
);

function isOwnOrder(order) {
    return isOfflineOrderOwnedBy(order, props.currentUserId);
}

function confirmDiscard(clientUuid) {
    pendingDiscardUuid.value = null;
    emit('discard-order', clientUuid);
}

function formatDateTime(isoString) {
    if (!isoString) {
        return '';
    }
    const parsed = new Date(isoString);
    if (Number.isNaN(parsed.getTime())) {
        return String(isoString);
    }
    return new Intl.DateTimeFormat('vi-VN', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(parsed);
}
</script>
