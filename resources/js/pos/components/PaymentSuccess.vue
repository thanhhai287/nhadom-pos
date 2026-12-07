<template>
    <div v-if="sale" class="pos-modal-backdrop" role="dialog" aria-modal="true" aria-label="Thanh toán thành công">
        <div class="pos-modal-drawer pos-payment-success">
            <header class="pos-modal-drawer__header">
                <h2 class="pos-modal-drawer__title">
                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                    <span>Thanh toán thành công</span>
                </h2>
            </header>

            <div class="pos-modal-drawer__body pos-payment-success__body">
                <div class="pos-payment-success__hero">
                    <div class="pos-payment-success__icon">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    </div>
                    <h3 class="pos-payment-success__heading">Đã lưu đơn hàng</h3>
                    <p class="pos-payment-success__hint">
                        Nhấn phím <strong>Enter</strong> để bắt đầu đơn mới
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
                </div>

                <div v-if="copyFeedback" class="pos-alert pos-alert--info" role="status">
                    {{ copyFeedback }}
                </div>
            </div>

            <footer class="pos-modal-drawer__footer pos-payment-success__footer">
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary"
                    @click="emit('print')"
                >
                    <i class="bi bi-printer" aria-hidden="true"></i>
                    <span>In hóa đơn</span>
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
import { formatPrice } from '../composables/useMoney';

defineProps({
    sale: {
        type: Object,
        default: null,
    },
    copyFeedback: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['print', 'copy-receipt', 'new-order']);
</script>
