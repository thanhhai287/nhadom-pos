<template>
    <div v-if="isAccountConfigured && amount > 0" class="pos-vietqr" aria-label="Thông tin chuyển khoản VietQR">
        <div class="pos-vietqr__header">
            <span class="pos-vietqr__badge">
                <i class="bi bi-qr-code-scan" aria-hidden="true"></i>
                <span>Chuyển khoản VietQR</span>
            </span>
            <span v-if="webhookConfirmed" class="pos-vietqr__status is-confirmed">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <span>Đã nhận tiền tự động</span>
            </span>
            <span v-else-if="isPolling" class="pos-vietqr__status is-polling">
                <span>Đang chờ xác nhận ngân hàng...</span>
            </span>
        </div>

        <div class="pos-vietqr__content">
            <div v-if="showQrImage" class="pos-vietqr__qr-wrap">
                <img
                    :src="qrImageUrl"
                    alt="Mã VietQR thanh toán"
                    class="pos-vietqr__qr-img"
                    @error="handleImageError"
                >
            </div>
            <div v-else class="pos-vietqr__fallback" role="region" aria-label="Thông tin tài khoản dạng chữ">
                <div class="pos-vietqr__fallback-title">
                    <i class="bi bi-bank2" aria-hidden="true"></i>
                    <span>
                        {{ config?.enabled === false ? 'Chuyển khoản theo thông tin tài khoản' : 'Không tải được ảnh QR — vui lòng chuyển khoản theo thông tin sau' }}
                    </span>
                </div>
            </div>

            <div class="pos-vietqr__details">
                <div class="pos-vietqr__detail-row">
                    <span>Ngân hàng</span>
                    <strong>{{ config.bank_short_name || config.bank_bin }}</strong>
                </div>
                <div class="pos-vietqr__detail-row">
                    <span>Số tài khoản</span>
                    <strong class="pos-vietqr__mono">{{ config.bank_account_no }}</strong>
                </div>
                <div v-if="config.bank_account_name" class="pos-vietqr__detail-row">
                    <span>Chủ tài khoản</span>
                    <strong>{{ config.bank_account_name }}</strong>
                </div>
                <div class="pos-vietqr__detail-row">
                    <span>Số tiền CK</span>
                    <strong class="pos-vietqr__amount">{{ formatPrice(amount) }}</strong>
                </div>
                <div v-if="paymentRef" class="pos-vietqr__detail-row">
                    <span>Nội dung CK</span>
                    <strong class="pos-vietqr__ref">{{ paymentRef }}</strong>
                </div>
            </div>
        </div>

        <div class="pos-vietqr__actions">
            <button
                type="button"
                class="pos-btn pos-btn--primary pos-vietqr__confirm-btn"
                :disabled="disabled"
                @click="emit('confirm-received')"
            >
                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                <span>Đã nhận tiền</span>
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { formatPrice } from '../composables/useMoney';
import { buildVietQrImageUrl, hasVietQrAccount } from '../composables/useVietQr';

const props = defineProps({
    config: {
        type: Object,
        default: () => ({}),
    },
    amount: {
        type: Number,
        default: 0,
    },
    paymentRef: {
        type: String,
        default: '',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    isPolling: {
        type: Boolean,
        default: false,
    },
    webhookConfirmed: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['confirm-received']);

const imageError = ref(false);

const isAccountConfigured = computed(() => hasVietQrAccount(props.config));

const qrImageUrl = computed(() =>
    buildVietQrImageUrl(props.amount, props.paymentRef, props.config)
);

const showQrImage = computed(
    () => Boolean(props.config?.enabled !== false && qrImageUrl.value && !imageError.value)
);

watch(qrImageUrl, () => {
    imageError.value = false;
});

function handleImageError() {
    imageError.value = true;
}
</script>
