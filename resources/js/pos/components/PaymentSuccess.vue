<template>
    <div
        v-if="sale"
        class="pos-modal-backdrop"
        role="dialog"
        aria-modal="true"
        :aria-label="sale.is_offline ? 'Đã lưu đơn ngoại tuyến' : 'Thanh toán thành công'"
    >
        <div class="pos-modal-drawer pos-payment-success">
            <header class="pos-modal-drawer__header">
                <h2 class="pos-modal-drawer__title">
                    <i
                        class="bi"
                        :class="sale.is_offline ? 'bi-cloud-check-fill' : 'bi-check-circle-fill'"
                        aria-hidden="true"
                    ></i>
                    <span>{{ sale.is_offline ? 'Đã lưu đơn ngoại tuyến' : 'Thanh toán thành công' }}</span>
                </h2>
            </header>

            <div class="pos-modal-drawer__body pos-payment-success__body">
                <div class="pos-payment-success__hero">
                    <div class="pos-payment-success__icon">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    </div>
                    <h3 class="pos-payment-success__heading">
                        {{ sale.is_offline ? 'Đã lưu đơn ngoại tuyến' : 'Đã lưu đơn hàng' }}
                    </h3>
                    <p class="pos-payment-success__hint">
                        <template v-if="sale.is_offline">
                            Đơn hàng sẽ tự động đồng bộ khi có mạng. Nhấn phím <strong>Enter</strong> để bắt đầu đơn mới
                        </template>
                        <template v-else>
                            Nhấn phím <strong>Enter</strong> để bắt đầu đơn mới
                        </template>
                    </p>
                </div>

                <div class="pos-payment-success__card">
                    <div class="pos-payment-success__row">
                        <span>Mã đơn</span>
                        <strong>{{ sale.reference }}</strong>
                    </div>
                    <div v-if="sale.customer_name" class="pos-payment-success__row">
                        <span>Khách hàng</span>
                        <strong>{{ sale.customer_name }}</strong>
                    </div>
                    <div class="pos-payment-success__row">
                        <span>Tổng tiền</span>
                        <strong class="pos-payment-success__total">{{ formatPrice(sale.total) }}</strong>
                    </div>
                    <div v-if="sale.due > 0" class="pos-payment-success__row is-shortfall">
                        <span>Ghi nợ còn lại</span>
                        <strong>{{ formatPrice(sale.due) }}</strong>
                    </div>
                    <div v-else class="pos-payment-success__row">
                        <span>Tiền thừa</span>
                        <strong class="pos-payment-success__change">{{ formatPrice(sale.change) }}</strong>
                    </div>
                    <div v-if="Number(sale.points_redeemed) > 0" class="pos-payment-success__row">
                        <span>Điểm đã dùng</span>
                        <strong>-{{ formatNumber(sale.points_redeemed) }} điểm</strong>
                    </div>
                    <div v-if="Number(sale.points_earned) > 0" class="pos-payment-success__row">
                        <span>Điểm cộng thêm</span>
                        <strong class="text-success">+{{ formatNumber(sale.points_earned) }} điểm</strong>
                    </div>
                    <div
                        v-if="Number(sale.customer_points) > 0 || Number(sale.points_earned) > 0 || Number(sale.points_redeemed) > 0"
                        class="pos-payment-success__row"
                    >
                        <span>Tổng điểm tích lũy</span>
                        <strong>{{ formatNumber(sale.customer_points || 0) }} điểm</strong>
                    </div>
                </div>

                <div class="pos-payment-success__print-sizes" role="group" aria-label="Chọn khổ giấy in hóa đơn">
                    <span class="pos-payment-success__print-label">Khổ giấy in:</span>
                    <div class="pos-discount-toggle">
                        <button
                            v-for="opt in paperSizes"
                            :key="opt.value"
                            type="button"
                            class="pos-btn pos-discount-toggle__btn"
                            :class="{ 'is-active': selectedSize === opt.value }"
                            @click="selectedSize = opt.value"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                </div>

                <div v-if="copyFeedback" class="pos-alert pos-alert--info" role="status">
                    {{ copyFeedback }}
                </div>
            </div>

            <footer class="pos-modal-drawer__footer pos-payment-success__footer">
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary"
                    @click="emit('print', selectedSize)"
                >
                    <i class="bi bi-printer" aria-hidden="true"></i>
                    <span>
                        {{ sale.is_offline ? `In phiếu tạm (${selectedSize.toUpperCase()})` : `In hóa đơn (${selectedSize.toUpperCase()})` }}
                    </span>
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--outline-accent"
                    @click="emit('copy-receipt')"
                >
                    <i class="bi bi-clipboard-check" aria-hidden="true"></i>
                    <span>Sao chép ảnh hóa đơn</span>
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--primary"
                    @click="emit('new-order')"
                >
                    <i class="bi bi-plus-circle" aria-hidden="true"></i>
                    <span>Đơn mới (Enter)</span>
                </button>
            </footer>
        </div>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import { formatNumber, formatPrice } from '../composables/useMoney';

const paperSizes = [
    { value: 'k57', label: 'K57' },
    { value: 'k80', label: 'K80' },
    { value: 'a4', label: 'A4' },
];

const props = defineProps({
    sale: {
        type: Object,
        default: null,
    },
    defaultPaperSize: {
        type: String,
        default: 'k80',
    },
    copyFeedback: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['print', 'copy-receipt', 'new-order']);

const selectedSize = ref(props.defaultPaperSize || 'k80');

watch(
    () => [props.sale?.sale_id, props.defaultPaperSize],
    () => {
        selectedSize.value = props.defaultPaperSize || 'k80';
    }
);
</script>
