<template>
    <div class="nd-cdisplay" data-testid="customer-display-root">
        <header class="nd-cdisplay__header">
            <div class="nd-cdisplay__brand">
                <div class="nd-cdisplay__brand-mark" aria-hidden="true">
                    <i class="bi bi-shop"></i>
                </div>
                <div>
                    <h1 class="nd-cdisplay__store-name">{{ resolvedStoreName }}</h1>
                    <div class="nd-cdisplay__greeting">
                        Xin chào <strong>{{ currentState.customer_name || 'Quý khách' }}</strong>
                        <span v-if="currentState.customer_points > 0" class="nd-cdisplay__points-pill">
                            ★ {{ formatNumber(currentState.customer_points) }} điểm tích lũy
                        </span>
                    </div>
                </div>
            </div>

            <div class="nd-cdisplay__header-right">
                <span
                    class="nd-cdisplay__conn-badge"
                    :class="isConnected ? 'is-connected' : 'is-waiting'"
                    data-testid="customer-display-connection"
                >
                    <span class="nd-cdisplay__conn-dot" aria-hidden="true"></span>
                    <span>{{ isConnected ? 'Đang đồng bộ trực tiếp' : 'Đang chờ quầy thu ngân' }}</span>
                </span>
                <button
                    type="button"
                    class="nd-cdisplay__fs-btn"
                    title="Yêu cầu đồng bộ lại từ quầy thu ngân"
                    data-testid="customer-display-resync-btn"
                    @click="handleResync"
                >
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                    <span>Đồng bộ</span>
                </button>
                <button
                    type="button"
                    class="nd-cdisplay__fs-btn"
                    title="Chuyển chế độ toàn màn hình"
                    @click="toggleFullscreen"
                >
                    <i class="bi bi-arrows-fullscreen" aria-hidden="true"></i>
                    <span>Toàn màn hình</span>
                </button>
            </div>
        </header>

        <!-- Trạng thái 1: Màn hình Lời cảm ơn sau khi hoàn tất thanh toán -->
        <main
            v-if="currentState.mode === 'thank_you' && currentState.thank_you"
            class="nd-cdisplay__stage nd-cdisplay__stage--center"
            data-testid="customer-display-thank-you"
        >
            <div class="nd-cdisplay__thank-card">
                <div class="nd-cdisplay__thank-icon" aria-hidden="true">
                    <i class="bi bi-check2-circle"></i>
                </div>
                <h2 class="nd-cdisplay__thank-title">Xin chân thành cảm ơn Quý khách!</h2>
                <p class="nd-cdisplay__thank-subtitle">
                    Chúc Quý khách một ngày tốt lành và hẹn gặp lại tại
                    <strong>{{ resolvedStoreName }}</strong>.
                </p>

                <div class="nd-cdisplay__thank-grid">
                    <div class="nd-cdisplay__thank-stat">
                        <span>Tổng thanh toán</span>
                        <strong>{{ formatPrice(currentState.thank_you.total) }}</strong>
                    </div>
                    <div class="nd-cdisplay__thank-stat">
                        <span>Khách thanh toán</span>
                        <strong>{{ formatPrice(currentState.thank_you.paid) }}</strong>
                    </div>
                    <div v-if="currentState.thank_you.change > 0" class="nd-cdisplay__thank-stat is-highlight">
                        <span>Tiền thừa trả Quý khách</span>
                        <strong>{{ formatPrice(currentState.thank_you.change) }}</strong>
                    </div>
                    <div v-if="currentState.thank_you.points_earned > 0" class="nd-cdisplay__thank-stat is-highlight">
                        <span>Điểm thưởng cộng thêm</span>
                        <strong>+{{ formatNumber(currentState.thank_you.points_earned) }} điểm</strong>
                    </div>
                </div>

                <div v-if="currentState.thank_you.reference" class="nd-cdisplay__thank-ref">
                    Mã hóa đơn: <strong>{{ currentState.thank_you.reference }}</strong>
                </div>
            </div>
        </main>

        <!-- Trạng thái 2: Màn hình chào khi giỏ hàng đang trống -->
        <main
            v-else-if="currentState.mode === 'idle' || currentState.items.length === 0"
            class="nd-cdisplay__stage nd-cdisplay__stage--center"
            data-testid="customer-display-welcome"
        >
            <div class="nd-cdisplay__welcome-card">
                <div class="nd-cdisplay__welcome-icon" aria-hidden="true">
                    <i class="bi bi-bag-heart"></i>
                </div>
                <h2 class="nd-cdisplay__welcome-title">Kính chào Quý khách!</h2>
                <p class="nd-cdisplay__welcome-subtitle">
                    Vui lòng đặt sản phẩm lên quầy để nhân viên quét mã và kiểm tra đơn giá trực tiếp trên màn hình này.
                </p>
            </div>
        </main>

        <!-- Trạng thái 3: Hiển thị Giỏ hàng, Chiết khấu, Tổng tiền lớn & Mã VietQR động -->
        <main v-else class="nd-cdisplay__stage nd-cdisplay__stage--split" data-testid="customer-display-cart">
            <section class="nd-cdisplay__cart-panel" aria-label="Danh sách sản phẩm trong đơn">
                <div class="nd-cdisplay__panel-header">
                    <h2>Chi tiết giỏ hàng</h2>
                    <span class="nd-cdisplay__qty-badge">{{ currentState.total_quantity }} sản phẩm</span>
                </div>

                <div class="nd-cdisplay__items-scroll" data-testid="customer-display-items">
                    <div
                        v-for="item in currentState.items"
                        :key="item.key"
                        class="nd-cdisplay__item-row"
                        data-testid="customer-display-item"
                    >
                        <div class="nd-cdisplay__item-info">
                            <div class="nd-cdisplay__item-name">
                                {{ item.product_name }}
                                <span v-if="item.variant_label" class="nd-cdisplay__item-variant">
                                    ({{ item.variant_label }})
                                </span>
                            </div>
                            <div class="nd-cdisplay__item-unit-meta">
                                Đơn giá: {{ formatPrice(item.unit_price) }}
                                <template v-if="item.unit_name"> / {{ item.unit_name }}</template>
                                <span v-if="item.line_discount > 0" class="nd-cdisplay__item-discount">
                                    (Giảm {{ formatPrice(item.line_discount) }})
                                </span>
                            </div>
                        </div>

                        <div class="nd-cdisplay__item-qty">
                            x{{ item.quantity }}
                        </div>

                        <div class="nd-cdisplay__item-subtotal">
                            {{ formatPrice(item.line_subtotal) }}
                        </div>
                    </div>

                    <div
                        v-for="gift in currentState.gift_items"
                        :key="gift.key"
                        class="nd-cdisplay__item-row is-gift"
                        data-testid="customer-display-gift"
                    >
                        <div class="nd-cdisplay__item-info">
                            <div class="nd-cdisplay__item-name">
                                🎁 {{ gift.product_name }}
                                <span v-if="gift.variant_label" class="nd-cdisplay__item-variant">
                                    ({{ gift.variant_label }})
                                </span>
                            </div>
                            <div class="nd-cdisplay__item-unit-meta">
                                Quà tặng khuyến mãi {{ gift.promotion_name ? `— ${gift.promotion_name}` : '' }}
                            </div>
                        </div>
                        <div class="nd-cdisplay__item-qty">x{{ gift.quantity }}</div>
                        <div class="nd-cdisplay__item-subtotal is-free">0 ₫</div>
                    </div>
                </div>
            </section>

            <aside class="nd-cdisplay__summary-panel" aria-label="Tổng kết thanh toán và mã QR">
                <div class="nd-cdisplay__totals-card">
                    <div class="nd-cdisplay__summary-row">
                        <span>Tạm tính ({{ currentState.total_quantity }} sản phẩm)</span>
                        <strong>{{ formatPrice(currentState.items_subtotal) }}</strong>
                    </div>

                    <div v-if="currentState.order_discount_amount > 0" class="nd-cdisplay__summary-row is-discount">
                        <span>Chiết khấu đơn hàng</span>
                        <strong>-{{ formatPrice(currentState.order_discount_amount) }}</strong>
                    </div>

                    <div v-if="currentState.promotion_discount_amount > 0" class="nd-cdisplay__summary-row is-discount">
                        <span>
                            🎁 Khuyến mãi
                            <template v-if="currentState.promotion_names.length > 0">
                                ({{ currentState.promotion_names.join(', ') }})
                            </template>
                        </span>
                        <strong>-{{ formatPrice(currentState.promotion_discount_amount) }}</strong>
                    </div>

                    <div v-if="currentState.voucher_discount_amount > 0" class="nd-cdisplay__summary-row is-discount">
                        <span>
                            🏷️ Mã giảm giá
                            <template v-if="currentState.voucher_code">({{ currentState.voucher_code }})</template>
                        </span>
                        <strong>-{{ formatPrice(currentState.voucher_discount_amount) }}</strong>
                    </div>

                    <div class="nd-cdisplay__grand-total" data-testid="customer-display-total">
                        <span class="nd-cdisplay__grand-total-label">TỔNG TIỀN PHẢI TRẢ</span>
                        <strong class="nd-cdisplay__grand-total-amount">
                            {{ formatPrice(currentState.total_price) }}
                        </strong>
                    </div>
                </div>

                <div
                    v-if="activeVietQr"
                    class="nd-cdisplay__qr-card"
                    data-testid="customer-display-vietqr"
                >
                    <div class="nd-cdisplay__qr-header">
                        <span>
                            <i class="bi bi-qr-code-scan" aria-hidden="true"></i>
                            Quét mã VietQR để chuyển khoản
                        </span>
                        <span
                            v-if="activeVietQr.webhook_confirmed"
                            class="nd-cdisplay__qr-confirmed"
                        >
                            Đã nhận thanh toán!
                        </span>
                    </div>

                    <div class="nd-cdisplay__qr-body">
                        <div v-if="activeVietQr.qr_image_url && !qrLoadError" class="nd-cdisplay__qr-img-box">
                            <img
                                :src="activeVietQr.qr_image_url"
                                alt="Mã VietQR thanh toán"
                                class="nd-cdisplay__qr-img"
                                data-testid="customer-display-qr-img"
                                @error="qrLoadError = true"
                            >
                        </div>

                        <div class="nd-cdisplay__qr-info">
                            <div class="nd-cdisplay__qr-row">
                                <span>Ngân hàng</span>
                                <strong>{{ activeVietQr.bank_name }}</strong>
                            </div>
                            <div class="nd-cdisplay__qr-row">
                                <span>Số tài khoản</span>
                                <strong class="nd-cdisplay__mono">{{ activeVietQr.bank_account_no }}</strong>
                            </div>
                            <div v-if="activeVietQr.bank_account_name" class="nd-cdisplay__qr-row">
                                <span>Chủ tài khoản</span>
                                <strong>{{ activeVietQr.bank_account_name }}</strong>
                            </div>
                            <div class="nd-cdisplay__qr-row">
                                <span>Số tiền chuyển</span>
                                <strong class="nd-cdisplay__qr-amount">{{ formatPrice(activeVietQr.amount) }}</strong>
                            </div>
                            <div v-if="activeVietQr.payment_ref" class="nd-cdisplay__qr-row">
                                <span>Nội dung CK</span>
                                <strong class="nd-cdisplay__mono nd-cdisplay__qr-ref">{{ activeVietQr.payment_ref }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </aside>
        </main>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    CUSTOMER_DISPLAY_CHANNEL_NAME,
    buildCustomerDisplaySnapshot,
    createCustomerDisplaySubscriber,
} from './composables/useCustomerDisplayChannel';
import { formatNumber, formatPrice } from './composables/useMoney';
import { buildVietQrImageUrl, hasVietQrAccount } from './composables/useVietQr';

const props = defineProps({
    storeName: {
        type: String,
        default: 'Nha Dom POS',
    },
    store_name: {
        type: String,
        default: '',
    },
    vietqrConfig: {
        type: Object,
        default: null,
    },
    vietqr_config: {
        type: Object,
        default: null,
    },
    channelName: {
        type: String,
        default: CUSTOMER_DISPLAY_CHANNEL_NAME,
    },
    channelConstructor: {
        type: Function,
        default: null,
    },
});

const resolvedStoreName = computed(() => props.storeName || props.store_name || 'Nha Dom POS');
const fallbackVietqrConfig = computed(() => props.vietqrConfig || props.vietqr_config || null);

const currentState = ref(buildCustomerDisplaySnapshot());
const isConnected = ref(false);
const qrLoadError = ref(false);
let subscriber = null;

const activeVietQr = computed(() => {
    const incoming = currentState.value?.vietqr;
    if (!incoming || !incoming.active || !(Number(incoming.amount) > 0)) {
        return null;
    }

    if (incoming.qr_image_url || incoming.bank_account_no) {
        return incoming;
    }

    if (hasVietQrAccount(fallbackVietqrConfig.value)) {
        return {
            ...incoming,
            bank_name:
                fallbackVietqrConfig.value.bank_short_name || fallbackVietqrConfig.value.bank_bin || '',
            bank_account_no: fallbackVietqrConfig.value.bank_account_no || '',
            bank_account_name: fallbackVietqrConfig.value.bank_account_name || '',
            qr_image_url: buildVietQrImageUrl(
                incoming.amount,
                incoming.payment_ref,
                fallbackVietqrConfig.value
            ),
        };
    }

    return incoming;
});

watch(
    () => activeVietQr.value?.qr_image_url,
    () => {
        qrLoadError.value = false;
    }
);

function handleResync() {
    subscriber?.requestSync();
}

function toggleFullscreen() {
    if (typeof document === 'undefined') {
        return;
    }
    if (!document.fullscreenElement && document.documentElement?.requestFullscreen) {
        document.documentElement.requestFullscreen().catch(() => {});
    } else if (document.exitFullscreen) {
        document.exitFullscreen().catch(() => {});
    }
}

onMounted(() => {
    subscriber = createCustomerDisplaySubscriber({
        channelName: props.channelName,
        ChannelCtor: props.channelConstructor || null,
        onState: (nextState) => {
            currentState.value = nextState;
            isConnected.value = true;
        },
    });
    subscriber.requestSync();
});

onBeforeUnmount(() => {
    subscriber?.close();
    subscriber = null;
});
</script>
