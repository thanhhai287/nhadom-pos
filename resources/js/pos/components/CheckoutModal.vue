<template>
    <div v-if="open && items.length > 0" class="pos-modal-backdrop" role="dialog" aria-modal="true" aria-label="Xác nhận thanh toán">
        <div class="pos-modal-drawer">
            <header class="pos-modal-drawer__header">
                <h2 class="pos-modal-drawer__title">Xác nhận thanh toán</h2>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-modal-drawer__close"
                    :disabled="isSubmitting"
                    aria-label="Đóng cửa sổ thanh toán"
                    @click="emit('close')"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>

            <div class="pos-modal-drawer__body">
                <div v-if="error" class="pos-alert pos-alert--danger" role="alert">
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <span>{{ error }}</span>
                </div>

                <div class="pos-checkout-summary">
                    <div class="pos-checkout-summary__row">
                        <span>Khách hàng</span>
                        <strong>
                            {{ customerName }}
                            <template v-if="customerPhone"> ({{ customerPhone }})</template>
                        </strong>
                    </div>
                    <div class="pos-checkout-summary__row">
                        <span>Tổng số lượng</span>
                        <span>{{ totalQuantity }} sản phẩm</span>
                    </div>
                    <div class="pos-checkout-summary__row is-total">
                        <span>Tổng cộng</span>
                        <strong class="pos-checkout-summary__total">{{ formatPrice(totalPrice) }}</strong>
                    </div>
                    <div class="pos-checkout-summary__row">
                        <label for="pos-paid-input" class="pos-checkout-summary__label">Khách trả (₫)</label>
                        <input
                            id="pos-paid-input"
                            type="text"
                            inputmode="numeric"
                            class="pos-input pos-checkout-summary__paid-input"
                            :value="formattedPaid"
                            @input="emit('update:formattedPaid', $event.target.value)"
                        >
                    </div>
                    <div v-if="paid >= totalPrice" class="pos-checkout-summary__row">
                        <span>Tiền thừa</span>
                        <strong class="pos-checkout-summary__change">{{ formatPrice(paid - totalPrice) }}</strong>
                    </div>
                    <div v-else class="pos-checkout-summary__row is-shortfall">
                        <span>Còn thiếu</span>
                        <strong>{{ formatPrice(totalPrice - paid) }}</strong>
                    </div>
                </div>

                <div class="pos-payment-methods" role="radiogroup" aria-label="Phương thức thanh toán">
                    <button
                        type="button"
                        class="pos-btn pos-payment-methods__option"
                        :class="{ 'is-active': paymentMethod === 'Cash' }"
                        @click="emit('update:paymentMethod', 'Cash')"
                    >
                        <i class="bi bi-cash-coin" aria-hidden="true"></i>
                        <span>Tiền mặt</span>
                    </button>
                    <button
                        type="button"
                        class="pos-btn pos-payment-methods__option"
                        :class="{ 'is-active': paymentMethod === 'Bank Transfer' }"
                        @click="emit('update:paymentMethod', 'Bank Transfer')"
                    >
                        <i class="bi bi-bank" aria-hidden="true"></i>
                        <span>Chuyển khoản</span>
                    </button>
                </div>

                <div class="pos-quick-cash">
                    <button
                        v-for="suggestion in quickCashSuggestions"
                        :key="suggestion.label"
                        type="button"
                        class="pos-btn pos-quick-cash__btn"
                        :class="{
                            'is-selected': paid === suggestion.amount,
                            'is-exact': suggestion.isExact,
                        }"
                        @click="emit('select-cash', suggestion.amount)"
                    >
                        {{ suggestion.label }}
                    </button>
                </div>
            </div>

            <footer class="pos-modal-drawer__footer">
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary"
                    :disabled="isSubmitting"
                    @click="emit('close')"
                >
                    Quay lại
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--primary pos-modal-drawer__submit"
                    :disabled="paid < totalPrice || isSubmitting"
                    @click="emit('confirm')"
                >
                    <span v-if="isSubmitting" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                    <span>{{ isSubmitting ? 'Đang xử lý...' : 'Xác nhận' }}</span>
                </button>
            </footer>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { formatPrice } from '../composables/useMoney';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    customer: {
        type: Object,
        default: null,
    },
    items: {
        type: Array,
        default: () => [],
    },
    totalQuantity: {
        type: Number,
        default: 0,
    },
    totalPrice: {
        type: Number,
        default: 0,
    },
    paid: {
        type: Number,
        default: 0,
    },
    formattedPaid: {
        type: String,
        default: '0',
    },
    paymentMethod: {
        type: String,
        default: 'Cash',
    },
    quickCashSuggestions: {
        type: Array,
        default: () => [],
    },
    isSubmitting: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
});

const emit = defineEmits([
    'close',
    'confirm',
    'update:formattedPaid',
    'update:paymentMethod',
    'select-cash',
]);

const customerName = computed(() => props.customer?.customer_name || 'Khách lẻ');
const customerPhone = computed(() => props.customer?.customer_phone || '');
</script>
