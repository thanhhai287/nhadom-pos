<template>
    <div v-if="open" class="pos-modal-backdrop" role="dialog" aria-modal="true" aria-label="Quản lý ca bán hàng">
        <div class="pos-modal-drawer pos-shift-modal">
            <header class="pos-modal-drawer__header">
                <h2 class="pos-modal-drawer__title">
                    <i class="bi bi-cash-coin" aria-hidden="true"></i>
                    <span v-if="shift && shift.status === 'open'">Ca bán hàng #{{ shift.id }} (Đang mở)</span>
                    <span v-else-if="closedReport">Đã kết ca #{{ closedReport.shift.id }}</span>
                    <span v-else>Mở ca bán hàng mới</span>
                </h2>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-modal-drawer__close"
                    :disabled="isSubmitting"
                    aria-label="Đóng cửa sổ ca bán hàng"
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

                <!-- 1. Open active shift view & close form -->
                <template v-if="shift && shift.status === 'open'">
                    <div class="pos-checkout-summary">
                        <div class="pos-checkout-summary__row">
                            <span>Thu ngân</span>
                            <strong>{{ shift.user_name }}</strong>
                        </div>
                        <div class="pos-checkout-summary__row">
                            <span>Giờ mở ca</span>
                            <span>{{ shift.opened_at }}</span>
                        </div>
                        <div class="pos-checkout-summary__row">
                            <span>Số đơn trong ca</span>
                            <strong>{{ summary?.sales_count ?? 0 }} đơn</strong>
                        </div>
                        <div class="pos-checkout-summary__row">
                            <span>Tiền mặt (ròng)</span>
                            <span>{{ formatPrice(summary?.by_method?.Cash ?? 0) }}</span>
                        </div>
                        <div class="pos-checkout-summary__row">
                            <span>Chuyển khoản</span>
                            <span>{{ formatPrice(summary?.by_method?.['Bank Transfer'] ?? 0) }}</span>
                        </div>
                        <div class="pos-checkout-summary__row">
                            <span>Thẻ / Ví điện tử</span>
                            <span>{{ formatPrice((summary?.by_method?.Card ?? 0) + (summary?.by_method?.['E-Wallet'] ?? 0)) }}</span>
                        </div>
                        <div class="pos-checkout-summary__row">
                            <span>Tiền mặt đầu ca (+)</span>
                            <span>{{ formatPrice(summary?.opening_cash ?? shift.opening_cash) }}</span>
                        </div>
                        <div v-if="(summary?.cash_refunds ?? 0) > 0" class="pos-checkout-summary__row is-shortfall">
                            <span>Hoàn trả tiền mặt (-)</span>
                            <span>-{{ formatPrice(summary?.cash_refunds ?? 0) }}</span>
                        </div>
                        <div class="pos-checkout-summary__row is-total">
                            <span>Tiền mặt dự kiến trong két</span>
                            <strong class="pos-checkout-summary__total">{{ formatPrice(expectedCash) }}</strong>
                        </div>
                    </div>

                    <div class="pos-shift-form">
                        <label for="pos-shift-counted-cash" class="pos-shift-form__label">
                            Tiền mặt đếm thực tế cuối ca (₫)
                        </label>
                        <input
                            id="pos-shift-counted-cash"
                            type="text"
                            inputmode="numeric"
                            class="pos-input pos-shift-form__input"
                            :value="formatNumber(countedCash)"
                            @input="countedCash = parseMoney($event.target.value)"
                        >

                        <div class="pos-shift-form__diff" :class="diffClass">
                            <span>Chênh lệch:</span>
                            <strong>{{ difference > 0 ? '+' : '' }}{{ formatPrice(difference) }}</strong>
                        </div>

                        <label for="pos-shift-close-note" class="pos-shift-form__label">
                            Ghi chú bàn giao ca
                        </label>
                        <input
                            id="pos-shift-close-note"
                            type="text"
                            class="pos-input"
                            placeholder="Ghi chú bàn giao hoặc lý do chênh lệch..."
                            v-model="closeNote"
                        >
                    </div>
                </template>

                <!-- 2. Closed shift handover result -->
                <template v-else-if="closedReport">
                    <div class="pos-alert pos-alert--info">
                        Đã kết ca và khóa sổ thành công!
                    </div>
                    <div class="pos-checkout-summary">
                        <div class="pos-checkout-summary__row">
                            <span>Tiền mặt dự kiến</span>
                            <strong>{{ formatPrice(closedReport.summary.expected_cash) }}</strong>
                        </div>
                        <div class="pos-checkout-summary__row">
                            <span>Tiền mặt đếm thực tế</span>
                            <strong>{{ formatPrice(closedReport.summary.counted_cash) }}</strong>
                        </div>
                        <div class="pos-checkout-summary__row is-total">
                            <span>Chênh lệch</span>
                            <strong>{{ closedReport.summary.difference > 0 ? '+' : '' }}{{ formatPrice(closedReport.summary.difference) }}</strong>
                        </div>
                    </div>
                    <div class="pos-shift-print-actions">
                        <button
                            type="button"
                            class="pos-btn pos-btn--secondary"
                            @click="emit('print-handover', { url: closedReport.shift.print_k80_url, size: 'k80' })"
                        >
                            <i class="bi bi-printer" aria-hidden="true"></i>
                            <span>In phiếu K80</span>
                        </button>
                        <button
                            type="button"
                            class="pos-btn pos-btn--outline-accent"
                            @click="emit('print-handover', { url: closedReport.shift.print_a4_url, size: 'a4' })"
                        >
                            <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                            <span>In phiếu A4</span>
                        </button>
                    </div>
                </template>

                <!-- 3. Open new shift form -->
                <template v-else>
                    <div v-if="requireShift" class="pos-alert pos-alert--info">
                        Vui lòng nhập tiền mặt đầu ca để bắt đầu bán hàng tại quầy.
                    </div>
                    <div class="pos-shift-form">
                        <label for="pos-shift-opening-cash" class="pos-shift-form__label">
                            Tiền mặt đầu ca trong két (₫)
                        </label>
                        <input
                            id="pos-shift-opening-cash"
                            type="text"
                            inputmode="numeric"
                            class="pos-input pos-shift-form__input"
                            :value="formatNumber(openingCash)"
                            @input="openingCash = parseMoney($event.target.value)"
                        >

                        <label for="pos-shift-open-note" class="pos-shift-form__label">
                            Ghi chú mở ca (tùy chọn)
                        </label>
                        <input
                            id="pos-shift-open-note"
                            type="text"
                            class="pos-input"
                            placeholder="VD: Nhận bàn giao tiền lẻ đầu ngày..."
                            v-model="openNote"
                        >
                    </div>
                </template>
            </div>

            <footer class="pos-modal-drawer__footer">
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary"
                    :disabled="isSubmitting"
                    @click="emit('close')"
                >
                    Đóng
                </button>
                <button
                    v-if="shift && shift.status === 'open'"
                    type="button"
                    class="pos-btn pos-btn--danger"
                    :disabled="isSubmitting"
                    @click="handleSubmitClose"
                >
                    <i class="bi bi-lock-fill" aria-hidden="true"></i>
                    <span>{{ isSubmitting ? 'Đang xử lý...' : 'Xác nhận kết ca' }}</span>
                </button>
                <button
                    v-else-if="closedReport"
                    type="button"
                    class="pos-btn pos-btn--primary"
                    @click="emit('start-open-form')"
                >
                    <i class="bi bi-play-circle" aria-hidden="true"></i>
                    <span>Mở ca mới</span>
                </button>
                <button
                    v-else
                    type="button"
                    class="pos-btn pos-btn--primary"
                    :disabled="isSubmitting"
                    @click="handleSubmitOpen"
                >
                    <i class="bi bi-play-circle" aria-hidden="true"></i>
                    <span>{{ isSubmitting ? 'Đang mở ca...' : 'Mở ca bán hàng' }}</span>
                </button>
            </footer>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { formatNumber, formatPrice, parseMoney } from '../composables/useMoney';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    requireShift: {
        type: Boolean,
        default: false,
    },
    shift: {
        type: Object,
        default: null,
    },
    summary: {
        type: Object,
        default: null,
    },
    closedReport: {
        type: Object,
        default: null,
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
    'open-shift',
    'close-shift',
    'print-handover',
    'start-open-form',
]);

const openingCash = ref(0);
const openNote = ref('');
const countedCash = ref(0);
const closeNote = ref('');

const expectedCash = computed(() =>
    Math.round(Number(props.summary?.expected_cash ?? props.shift?.opening_cash ?? 0))
);

const difference = computed(() => countedCash.value - expectedCash.value);

const diffClass = computed(() => {
    if (difference.value < 0) return 'is-negative';
    if (difference.value > 0) return 'is-positive';
    return 'is-exact';
});

watch(
    () => [props.open, expectedCash.value, props.shift?.id],
    () => {
        if (props.open) {
            countedCash.value = expectedCash.value;
            closeNote.value = props.shift?.note || '';
        }
    }
);

function handleSubmitOpen() {
    emit('open-shift', {
        opening_cash: openingCash.value,
        note: openNote.value.trim() || null,
    });
}

function handleSubmitClose() {
    emit('close-shift', {
        counted_cash: countedCash.value,
        note: closeNote.value.trim() || null,
    });
}
</script>
