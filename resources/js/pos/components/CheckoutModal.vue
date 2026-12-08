<template>
    <div
        v-if="open && items.length > 0"
        class="pos-modal-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pos-checkout-dialog-title"
    >
        <div ref="dialogRef" class="pos-modal-drawer pos-checkout-drawer" tabindex="-1">
            <header class="pos-modal-drawer__header">
                <h2 id="pos-checkout-dialog-title" class="pos-modal-drawer__title">Xác nhận thanh toán</h2>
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
                <div
                    v-if="isOffline"
                    class="pos-alert pos-alert--warning pos-offline-cash-only-alert"
                    role="alert"
                    data-testid="pos-offline-cash-only-notice"
                >
                    <i class="bi bi-wifi-off" aria-hidden="true"></i>
                    <span>Đang ngoại tuyến: chỉ hỗ trợ thanh toán Tiền mặt</span>
                </div>

                <div v-if="error" class="pos-alert pos-alert--danger" role="alert">
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <span>{{ error }}</span>
                </div>

                <div v-if="hasNonCashOverflow" class="pos-alert pos-alert--danger" role="alert">
                    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                    <span>Tổng tiền chuyển khoản/thẻ/ví không được vượt quá tổng tiền phải trả.</span>
                </div>

                <div v-if="hasPointsInvalid" class="pos-alert pos-alert--danger pos-loyalty-error" role="alert">
                    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                    <span>{{ pointsValidationMessage }}</span>
                </div>

                <div v-if="hasInvalidBuyerTaxCode" class="pos-alert pos-alert--danger pos-einvoice-error" role="alert">
                    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                    <span>Mã số thuế xuất hóa đơn phải gồm đúng 10 chữ số hoặc 13 số có gạch ngang (xxxxxxxxxx-xxx).</span>
                </div>

                <div class="pos-checkout-summary">
                    <div class="pos-checkout-summary__row">
                        <span>Khách hàng</span>
                        <strong>
                            {{ customerName }}
                            <template v-if="customerPhone"> ({{ customerPhone }})</template>
                        </strong>
                    </div>
                    <div v-if="isRealCustomer && loyaltyEnabled" class="pos-checkout-summary__row pos-checkout-summary__loyalty">
                        <span>Điểm tích lũy khách có</span>
                        <span>
                            <strong>{{ formatNumber(customerPoints) }} điểm</strong>
                            <template v-if="customerPoints > 0">
                                ({{ formatPrice(maxPointsAmountVnd) }})
                            </template>
                        </span>
                    </div>
                    <div class="pos-checkout-summary__row">
                        <span>Tổng số lượng</span>
                        <span>{{ totalQuantity }} sản phẩm</span>
                    </div>
                    <div v-if="orderDiscountAmount > 0 || promotionDiscountAmount > 0 || voucherDiscountAmount > 0" class="pos-checkout-summary__row">
                        <span>Tạm tính</span>
                        <span>{{ formatPrice(itemsSubtotal || totalPrice + orderDiscountAmount + promotionDiscountAmount + voucherDiscountAmount) }}</span>
                    </div>
                    <div v-if="orderDiscountAmount > 0" class="pos-checkout-summary__row is-discount">
                        <span>Chiết khấu đơn</span>
                        <span>-{{ formatPrice(orderDiscountAmount) }}</span>
                    </div>
                    <div v-if="promotionDiscountAmount > 0" class="pos-checkout-summary__row is-discount">
                        <span>🎁 Khuyến mãi</span>
                        <span>-{{ formatPrice(promotionDiscountAmount) }}</span>
                    </div>
                    <div v-if="voucherDiscountAmount > 0 && appliedVoucher" class="pos-checkout-summary__row is-discount">
                        <span>🏷️ Voucher ({{ appliedVoucher.code }})</span>
                        <span>-{{ formatPrice(voucherDiscountAmount) }}</span>
                    </div>
                    <div v-if="giftItems.length > 0" class="pos-checkout-summary__row">
                        <span>🎁 Quà tặng kèm</span>
                        <strong>{{ giftItems.reduce((s, g) => s + (Number(g.quantity) || 0), 0) }} SP (0 ₫)</strong>
                    </div>
                    <div class="pos-checkout-summary__row is-total">
                        <span>Tổng phải trả</span>
                        <strong class="pos-checkout-summary__total">{{ formatPrice(totalPrice) }}</strong>
                    </div>

                    <template v-if="isLegacyMode">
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
                    </template>
                    <template v-else>
                        <div class="pos-checkout-summary__row">
                            <span>Tổng khách trả</span>
                            <strong>{{ formatPrice(totalPaidAmount) }}</strong>
                        </div>
                    </template>

                    <div v-if="!hasNonCashOverflow && shortfallAmount === 0" class="pos-checkout-summary__row">
                        <span>Tiền thừa</span>
                        <strong class="pos-checkout-summary__change">{{ formatPrice(changeAmount) }}</strong>
                    </div>
                    <div v-else-if="!hasNonCashOverflow && shortfallAmount > 0" class="pos-checkout-summary__row is-shortfall">
                        <span>Còn thiếu</span>
                        <strong>{{ formatPrice(shortfallAmount) }}</strong>
                    </div>
                    <div
                        v-if="isRealCustomer && loyaltyEnabled && (estimatedPointsEarned > 0 || pointsRedeemedCount > 0)"
                        class="pos-checkout-summary__row pos-checkout-summary__loyalty-earn"
                    >
                        <span>Điểm cộng sau đơn</span>
                        <strong>+{{ formatNumber(estimatedPointsEarned) }} điểm</strong>
                    </div>
                </div>

                <template v-if="isLegacyMode">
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
                            v-if="!isOffline"
                            type="button"
                            class="pos-btn pos-payment-methods__option"
                            :class="{ 'is-active': paymentMethod === 'Bank Transfer' }"
                            @click="emit('update:paymentMethod', 'Bank Transfer')"
                        >
                            <i class="bi bi-bank" aria-hidden="true"></i>
                            <span>Chuyển khoản</span>
                        </button>
                    </div>
                </template>
                <template v-else>
                    <div class="pos-multi-payments" aria-label="Danh sách phương thức thanh toán">
                        <div class="pos-multi-payments__header">
                            <span class="pos-multi-payments__title">Phương thức thanh toán</span>
                            <button
                                v-if="!isOffline && payments.length < 5"
                                type="button"
                                class="pos-btn pos-btn--outline-accent pos-multi-payments__add-btn"
                                @click="emit('add-payment')"
                            >
                                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                <span>+ Thêm phương thức</span>
                            </button>
                        </div>

                        <div
                            v-if="payments.length === 1"
                            class="pos-payment-methods"
                            role="radiogroup"
                            aria-label="Chọn nhanh phương thức thanh toán"
                        >
                            <button
                                v-for="option in paymentMethodOptions"
                                :key="`tile-${option.value}`"
                                type="button"
                                role="radio"
                                :aria-checked="payments[0].method === option.value ? 'true' : 'false'"
                                class="pos-btn pos-payment-methods__option"
                                :class="{ 'is-active': payments[0].method === option.value }"
                                :data-testid="`pos-payment-tile-${option.value}`"
                                @click="handleRowMethodChange(payments[0], option.value)"
                            >
                                <i class="bi" :class="option.icon || 'bi-wallet2'" aria-hidden="true"></i>
                                <span>{{ option.label }}</span>
                            </button>
                        </div>

                        <div
                            v-for="(row, idx) in payments"
                            :key="row.id ?? idx"
                            class="pos-multi-payments__row-wrap"
                        >
                            <div class="pos-multi-payments__row">
                                <select
                                    class="pos-input pos-multi-payments__method-select"
                                    :value="row.method"
                                    :disabled="isOffline"
                                    :aria-label="`Phương thức dòng ${idx + 1}`"
                                    @change="handleRowMethodChange(row, $event.target.value)"
                                >
                                    <option
                                        v-for="option in paymentMethodOptions"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </option>
                                </select>

                                <input
                                    type="text"
                                    inputmode="numeric"
                                    class="pos-input pos-multi-payments__amount-input"
                                    :value="formatNumber(row.amount)"
                                    :aria-label="`Số tiền phương thức ${idx + 1}`"
                                    @input="handleRowAmountInput(row, $event.target.value)"
                                >

                                <button
                                    v-if="payments.length > 1"
                                    type="button"
                                    class="pos-btn pos-btn--icon pos-btn--outline-danger pos-multi-payments__remove-btn"
                                    :aria-label="`Xóa phương thức dòng ${idx + 1}`"
                                    @click="emit('remove-payment', row.id)"
                                >
                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                </button>
                            </div>

                            <div v-if="row.method === 'points'" class="pos-points-payment-helper">
                                <label class="pos-points-payment-helper__label">
                                    <span>Số điểm dùng:</span>
                                    <input
                                        type="number"
                                        min="0"
                                        :max="customerPoints"
                                        step="1"
                                        class="pos-input pos-points-payment-helper__input"
                                        :value="Math.floor((Number(row.amount) || 0) / pointValue)"
                                        aria-label="Số điểm tích lũy sử dụng"
                                        @input="handleRowPointsInput(row, $event.target.value)"
                                    >
                                </label>
                                <span class="pos-points-payment-helper__rate">
                                    (1 điểm = {{ formatPrice(pointValue) }})
                                </span>
                                <button
                                    v-if="customerPoints > 0"
                                    type="button"
                                    class="pos-btn pos-btn--outline-accent pos-points-payment-helper__max-btn"
                                    @click="applyMaxPointsForRow(row)"
                                >
                                    Tối đa
                                </button>
                            </div>
                        </div>
                    </div>
                </template>

                <VietQrBox
                    v-if="!isOffline && bankTransferAmount > 0 && vietqrConfig"
                    :config="vietqrConfig"
                    :amount="bankTransferAmount"
                    :payment-ref="paymentRef"
                    :disabled="!canConfirmCheckout || isSubmitting"
                    :is-polling="isPollingWebhook"
                    :webhook-confirmed="webhookConfirmed"
                    @confirm-received="emit('confirm')"
                />

                <slot name="vietqr"></slot>

                <div v-if="hasCashMethod && quickCashSuggestions.length > 0" class="pos-quick-cash">
                    <button
                        v-for="suggestion in quickCashSuggestions"
                        :key="suggestion.label"
                        type="button"
                        class="pos-btn pos-quick-cash__btn"
                        :class="{
                            'is-selected': cashAmount === suggestion.amount,
                            'is-exact': suggestion.isExact,
                        }"
                        @click="emit('select-cash', suggestion.amount)"
                    >
                        {{ suggestion.label }}
                    </button>
                </div>

                <template v-if="!isOffline && canSellOnCredit && isRealCustomer && shortfallAmount > 0 && !hasNonCashOverflow">
                    <div
                        v-if="isCreditLimitBlocked"
                        class="pos-alert pos-alert--danger pos-credit-limit-alert is-blocked"
                        role="alert"
                    >
                        <i class="bi bi-slash-circle-fill" aria-hidden="true"></i>
                        <span>
                            <strong>Chặn bán ghi nợ:</strong> {{ creditLimitMessage }}
                        </span>
                    </div>

                    <template v-else>
                        <div
                            v-if="isCreditLimitWarned"
                            class="pos-alert pos-alert--warning pos-credit-limit-alert is-warn"
                            role="alert"
                        >
                            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                            <span>
                                <strong>Cảnh báo hạn mức nợ:</strong> {{ creditLimitMessage }}
                            </span>
                        </div>

                        <div class="pos-credit-option">
                            <label class="pos-credit-option__label">
                                <input
                                    type="checkbox"
                                    class="pos-credit-option__checkbox"
                                    :checked="sellOnCredit"
                                    @change="emit('update:sellOnCredit', $event.target.checked)"
                                >
                                <span>Ghi nợ phần còn thiếu (<strong>{{ formatPrice(shortfallAmount) }}</strong>)</span>
                            </label>
                            <div
                                v-if="currentCustomerDebt > 0 || effectiveCreditLimitAmount !== null"
                                class="pos-credit-option__meta"
                            >
                                Nợ hiện tại: {{ formatPrice(currentCustomerDebt) }} &rarr; Sau đơn này:
                                <strong>{{ formatPrice(projectedCustomerDebt) }}</strong>
                                <template v-if="effectiveCreditLimitAmount !== null">
                                    (Hạn mức: {{ formatPrice(effectiveCreditLimitAmount) }})
                                </template>
                            </div>
                        </div>
                    </template>
                </template>
                <div
                    v-else-if="!isOffline && canSellOnCredit && !isRealCustomer && shortfallAmount > 0 && !hasNonCashOverflow"
                    class="pos-credit-hint"
                >
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <span>Chọn khách hàng cụ thể (không phải Khách lẻ) để ghi nợ phần còn thiếu.</span>
                </div>

                <div class="pos-einvoice-buyer">
                    <button
                        type="button"
                        class="pos-btn pos-einvoice-buyer__toggle"
                        data-testid="pos-einvoice-toggle"
                        :aria-expanded="isEInvoiceExpanded ? 'true' : 'false'"
                        @click="toggleEInvoiceSection"
                    >
                        <span class="pos-einvoice-buyer__toggle-title">
                            <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                            <span>Thông tin xuất hóa đơn (MST / Tên đơn vị)</span>
                            <span v-if="hasBuyerInvoiceInput" class="pos-einvoice-buyer__badge">Đã nhập</span>
                        </span>
                        <i
                            class="bi"
                            :class="isEInvoiceExpanded ? 'bi-chevron-up' : 'bi-chevron-down'"
                            aria-hidden="true"
                        ></i>
                    </button>

                    <div
                        v-if="isEInvoiceExpanded"
                        class="pos-einvoice-buyer__panel"
                        data-testid="pos-einvoice-panel"
                    >
                        <p class="pos-einvoice-buyer__hint">
                            Để trống nếu khách không yêu cầu xuất hóa đơn (mặc định: <strong>Người mua không lấy hóa đơn</strong>).
                        </p>
                        <div class="pos-einvoice-buyer__grid">
                            <div class="pos-einvoice-buyer__field">
                                <label for="pos-buyer-tax-code">Mã số thuế (MST)</label>
                                <input
                                    id="pos-buyer-tax-code"
                                    type="text"
                                    class="pos-input"
                                    placeholder="10 số hoặc xxxxxxxxxx-xxx"
                                    :value="normalizedBuyer.tax_code"
                                    @input="updateBuyerField('tax_code', $event.target.value)"
                                >
                            </div>
                            <div class="pos-einvoice-buyer__field">
                                <label for="pos-buyer-company-name">Tên đơn vị / Người mua</label>
                                <input
                                    id="pos-buyer-company-name"
                                    type="text"
                                    class="pos-input"
                                    placeholder="Người mua không lấy hóa đơn"
                                    :value="normalizedBuyer.company_name"
                                    @input="updateBuyerField('company_name', $event.target.value)"
                                >
                            </div>
                            <div class="pos-einvoice-buyer__field">
                                <label for="pos-buyer-company-address">Địa chỉ đơn vị (tùy chọn)</label>
                                <input
                                    id="pos-buyer-company-address"
                                    type="text"
                                    class="pos-input"
                                    placeholder="Địa chỉ ghi trên hóa đơn"
                                    :value="normalizedBuyer.company_address"
                                    @input="updateBuyerField('company_address', $event.target.value)"
                                >
                            </div>
                            <div class="pos-einvoice-buyer__field">
                                <label for="pos-buyer-email">Email nhận HĐĐT (tùy chọn)</label>
                                <input
                                    id="pos-buyer-email"
                                    type="email"
                                    class="pos-input"
                                    placeholder="ke-toan@congty.vn"
                                    :value="normalizedBuyer.email"
                                    @input="updateBuyerField('email', $event.target.value)"
                                >
                            </div>
                        </div>
                    </div>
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
                    :disabled="!canConfirmCheckout || isSubmitting"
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
import { computed, ref, watch } from 'vue';
import { useFocusTrap } from '../composables/useFocusTrap';
import { formatNumber, formatPrice, parseMoney } from '../composables/useMoney';
import VietQrBox from './VietQrBox.vue';

const basePaymentMethodOptions = [
    { value: 'cash', label: 'Tiền mặt', icon: 'bi-cash-coin' },
    { value: 'bank_transfer', label: 'Chuyển khoản', icon: 'bi-qr-code-scan' },
    { value: 'card', label: 'Thẻ', icon: 'bi-credit-card-2-front' },
    { value: 'ewallet', label: 'Ví điện tử', icon: 'bi-phone' },
];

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
    itemsSubtotal: {
        type: Number,
        default: 0,
    },
    orderDiscountAmount: {
        type: Number,
        default: 0,
    },
    promotionDiscountAmount: {
        type: Number,
        default: 0,
    },
    appliedPromotions: {
        type: Array,
        default: () => [],
    },
    giftItems: {
        type: Array,
        default: () => [],
    },
    appliedVoucher: {
        type: Object,
        default: null,
    },
    voucherDiscountAmount: {
        type: Number,
        default: 0,
    },
    totalPrice: {
        type: Number,
        default: 0,
    },
    payments: {
        type: Array,
        default: null,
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
    canSellOnCredit: {
        type: Boolean,
        default: false,
    },
    sellOnCredit: {
        type: Boolean,
        default: false,
    },
    vietqrConfig: {
        type: Object,
        default: null,
    },
    loyaltyConfig: {
        type: Object,
        default: null,
    },
    paymentRef: {
        type: String,
        default: '',
    },
    isPollingWebhook: {
        type: Boolean,
        default: false,
    },
    webhookConfirmed: {
        type: Boolean,
        default: false,
    },
    isSubmitting: {
        type: Boolean,
        default: false,
    },
    isOffline: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
    einvoiceBuyer: {
        type: Object,
        default: () => ({
            tax_code: '',
            company_name: '',
            company_address: '',
            email: '',
        }),
    },
});

const emit = defineEmits([
    'close',
    'confirm',
    'update:formattedPaid',
    'update:paymentMethod',
    'select-cash',
    'add-payment',
    'update-payment',
    'remove-payment',
    'update:sellOnCredit',
    'update:einvoiceBuyer',
]);

const manualEInvoiceToggle = ref(null);
const dialogRef = ref(null);

useFocusTrap(dialogRef, () => Boolean(props.open && props.items.length > 0));

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            // Next order starts with the e-invoice section in its default (collapsed) state
            manualEInvoiceToggle.value = null;
        }
    }
);
const BUYER_TAX_CODE_REGEX = /^\d{10}(?:-\d{3})?$/;

const normalizedBuyer = computed(() => ({
    tax_code: String(props.einvoiceBuyer?.tax_code ?? ''),
    company_name: String(props.einvoiceBuyer?.company_name ?? ''),
    company_address: String(props.einvoiceBuyer?.company_address ?? ''),
    email: String(props.einvoiceBuyer?.email ?? ''),
}));

const hasBuyerInvoiceInput = computed(() => {
    const b = normalizedBuyer.value;
    return Boolean(
        b.tax_code.trim() ||
        b.company_name.trim() ||
        b.company_address.trim() ||
        b.email.trim()
    );
});

const isEInvoiceExpanded = computed(() => {
    if (manualEInvoiceToggle.value !== null) {
        return manualEInvoiceToggle.value;
    }
    return hasBuyerInvoiceInput.value;
});

const hasInvalidBuyerTaxCode = computed(() => {
    const raw = normalizedBuyer.value.tax_code.trim();
    if (raw === '') {
        return false;
    }
    return !BUYER_TAX_CODE_REGEX.test(raw);
});

function toggleEInvoiceSection() {
    manualEInvoiceToggle.value = !isEInvoiceExpanded.value;
}

function updateBuyerField(field, value) {
    emit('update:einvoiceBuyer', {
        ...normalizedBuyer.value,
        [field]: String(value ?? ''),
    });
}

const isLegacyMode = computed(() => !Array.isArray(props.payments));

const normalizedRows = computed(() => {
    if (!isLegacyMode.value) {
        return props.payments.map((entry) => ({
            method: entry.method || 'cash',
            amount: Math.max(0, Math.round(Number(entry.amount) || 0)),
        }));
    }

    const method = props.paymentMethod === 'Bank Transfer' ? 'bank_transfer' : 'cash';
    return [
        {
            method,
            amount: Math.max(0, Math.round(Number(props.paid) || 0)),
        },
    ];
});

const cashAmount = computed(() =>
    normalizedRows.value
        .filter((row) => row.method === 'cash')
        .reduce((sum, row) => sum + row.amount, 0)
);

const nonCashAmount = computed(() =>
    normalizedRows.value
        .filter((row) => row.method !== 'cash')
        .reduce((sum, row) => sum + row.amount, 0)
);

const bankTransferAmount = computed(() =>
    normalizedRows.value
        .filter((row) => row.method === 'bank_transfer')
        .reduce((sum, row) => sum + row.amount, 0)
);

const totalPaidAmount = computed(() => cashAmount.value + nonCashAmount.value);

const hasCashMethod = computed(() => normalizedRows.value.some((row) => row.method === 'cash'));

const hasNonCashOverflow = computed(() => nonCashAmount.value > props.totalPrice);

const remainingForCash = computed(() => Math.max(0, props.totalPrice - nonCashAmount.value));

const changeAmount = computed(() => Math.max(0, cashAmount.value - remainingForCash.value));

const shortfallAmount = computed(() => {
    const netCollected = totalPaidAmount.value - changeAmount.value;
    return Math.max(0, props.totalPrice - netCollected);
});

const customerName = computed(() => props.customer?.customer_name || 'Khách lẻ');
const customerPhone = computed(() => props.customer?.customer_phone || '');
const isRealCustomer = computed(() => Boolean(props.customer && Number(props.customer.id) > 1));

const loyaltyEnabled = computed(() => props.loyaltyConfig?.enabled !== false);
const pointValue = computed(() => Math.max(1, Math.round(Number(props.loyaltyConfig?.point_value) || 1000)));
const earnAmount = computed(() => Math.max(1, Math.round(Number(props.loyaltyConfig?.earn_amount) || 10000)));
const allowPointsOnDiscount = computed(() => Boolean(props.loyaltyConfig?.allow_on_discounted_orders));
const customerPoints = computed(() =>
    isRealCustomer.value ? Math.max(0, Math.floor(Number(props.customer?.points) || 0)) : 0
);
const maxPointsAmountVnd = computed(() => customerPoints.value * pointValue.value);

const pointsPaymentAmount = computed(() =>
    normalizedRows.value
        .filter((row) => row.method === 'points')
        .reduce((sum, row) => sum + row.amount, 0)
);
const pointsRedeemedCount = computed(() => Math.floor(pointsPaymentAmount.value / pointValue.value));

const paymentMethodOptions = computed(() => {
    if (props.isOffline) {
        return [{ value: 'cash', label: 'Tiền mặt', icon: 'bi-cash-coin' }];
    }
    const hasExistingPointsRow = normalizedRows.value.some((row) => row.method === 'points');
    if ((isRealCustomer.value && loyaltyEnabled.value && customerPoints.value > 0) || hasExistingPointsRow) {
        return [...basePaymentMethodOptions, { value: 'points', label: 'Điểm tích lũy', icon: 'bi-stars' }];
    }
    return basePaymentMethodOptions;
});

const pointsValidationMessage = computed(() => {
    if (pointsPaymentAmount.value <= 0) {
        return '';
    }
    if (!loyaltyEnabled.value) {
        return 'Tính năng thanh toán bằng điểm tích lũy hiện đang tắt.';
    }
    if (!isRealCustomer.value) {
        return 'Khách lẻ không thể thanh toán bằng điểm tích lũy.';
    }
    if (pointsPaymentAmount.value % pointValue.value !== 0) {
        return `Số tiền thanh toán bằng điểm phải là bội số của ${formatPrice(pointValue.value)} (1 điểm).`;
    }
    if (pointsPaymentAmount.value > maxPointsAmountVnd.value) {
        return `Số điểm sử dụng không được vượt quá ${formatNumber(customerPoints.value)} điểm khách đang có (${formatPrice(maxPointsAmountVnd.value)}).`;
    }
    if (pointsPaymentAmount.value > props.totalPrice) {
        return 'Số tiền thanh toán bằng điểm không được vượt quá tổng tiền phải trả.';
    }
    return '';
});

const hasPointsInvalid = computed(() => pointsValidationMessage.value !== '');

const hasOrderAnyDiscount = computed(() => {
    if (
        props.orderDiscountAmount > 0 ||
        props.promotionDiscountAmount > 0 ||
        props.voucherDiscountAmount > 0 ||
        Boolean(props.appliedVoucher) ||
        (Array.isArray(props.appliedPromotions) && props.appliedPromotions.length > 0) ||
        (Array.isArray(props.giftItems) && props.giftItems.length > 0)
    ) {
        return true;
    }
    return (
        Array.isArray(props.items) &&
        props.items.some((item) => Number(item?.discount?.value) > 0)
    );
});

const estimatedPointsEarned = computed(() => {
    if (!isRealCustomer.value || !loyaltyEnabled.value) {
        return 0;
    }
    if (hasOrderAnyDiscount.value && !allowPointsOnDiscount.value) {
        return 0;
    }
    const earnBase = Math.max(0, props.totalPrice - pointsPaymentAmount.value);
    return Math.floor(earnBase / earnAmount.value);
});

const currentCustomerDebt = computed(() => Math.max(0, Math.round(Number(props.customer?.debt_amount) || 0)));
const projectedCustomerDebt = computed(() => currentCustomerDebt.value + shortfallAmount.value);

const effectiveCreditLimitAmount = computed(() => {
    const raw = props.customer?.credit_limit_amount;
    return raw !== null && raw !== undefined && raw !== '' ? Math.round(Number(raw)) : null;
});

const effectiveCreditLimitDays = computed(() => {
    const raw = props.customer?.credit_limit_days;
    return raw !== null && raw !== undefined && raw !== '' ? Math.round(Number(raw)) : null;
});

const effectiveCreditLimitMode = computed(() =>
    props.customer?.credit_limit_mode === 'warn' ? 'warn' : 'block'
);

const creditLimitViolations = computed(() => {
    if (!isRealCustomer.value || shortfallAmount.value <= 0) {
        return [];
    }

    const reasons = [];
    if (
        effectiveCreditLimitAmount.value !== null &&
        projectedCustomerDebt.value > effectiveCreditLimitAmount.value
    ) {
        reasons.push(
            `Tổng công nợ sau đơn hàng (${formatPrice(projectedCustomerDebt.value)}) vượt hạn mức nợ tối đa (${formatPrice(effectiveCreditLimitAmount.value)}).`
        );
    }

    const oldestDays = Math.max(0, Math.round(Number(props.customer?.oldest_debt_days) || 0));
    const hasUnpaidInvoice = Boolean(
        props.customer?.has_unpaid_invoice ?? (currentCustomerDebt.value > 0 && oldestDays > 0)
    );
    const isOverdueByDays =
        Boolean(props.customer?.is_overdue) ||
        (effectiveCreditLimitDays.value !== null &&
            hasUnpaidInvoice &&
            oldestDays > effectiveCreditLimitDays.value);

    if (isOverdueByDays) {
        reasons.push(
            `Khách hàng đang có hóa đơn nợ quá hạn ${oldestDays} ngày${effectiveCreditLimitDays.value !== null ? ` (vượt giới hạn ${effectiveCreditLimitDays.value} ngày)` : ''}.`
        );
    }

    return reasons;
});

const creditLimitMessage = computed(() => creditLimitViolations.value.join(' '));
const isCreditLimitBlocked = computed(
    () => creditLimitViolations.value.length > 0 && effectiveCreditLimitMode.value === 'block'
);
const isCreditLimitWarned = computed(
    () => creditLimitViolations.value.length > 0 && effectiveCreditLimitMode.value === 'warn'
);

const canConfirmCheckout = computed(() => {
    if (props.isOffline) {
        if (nonCashAmount.value > 0 || shortfallAmount.value > 0 || hasInvalidBuyerTaxCode.value) {
            return false;
        }
        return true;
    }
    if (hasNonCashOverflow.value || hasPointsInvalid.value || hasInvalidBuyerTaxCode.value) {
        return false;
    }
    if (shortfallAmount.value === 0) {
        return true;
    }
    if (isCreditLimitBlocked.value) {
        return false;
    }
    return props.canSellOnCredit && isRealCustomer.value && props.sellOnCredit;
});

function computeMaxPointsVndForRow(row) {
    if (!isRealCustomer.value || !loyaltyEnabled.value || customerPoints.value <= 0) {
        return 0;
    }
    const otherPaid = (props.payments || [])
        .filter((entry) => entry.id !== row.id)
        .reduce((sum, entry) => sum + Math.max(0, Math.round(Number(entry.amount) || 0)), 0);
    const remaining = Math.max(0, props.totalPrice - otherPaid);
    const maxPtsByOrder = Math.floor(remaining / pointValue.value);
    const usablePts = Math.max(0, Math.min(customerPoints.value, maxPtsByOrder));
    return usablePts * pointValue.value;
}

function handleRowMethodChange(row, nextMethod) {
    const method = nextMethod || 'cash';
    let nextAmount = Math.max(0, Math.round(Number(row.amount) || 0));
    if (method === 'points') {
        nextAmount = computeMaxPointsVndForRow(row);
    }
    emit('update-payment', {
        id: row.id,
        method,
        amount: nextAmount,
    });
}

function handleRowPointsInput(row, rawPoints) {
    const parsed = Number.parseInt(String(rawPoints ?? '').replace(/[^0-9]/g, ''), 10);
    const pts = Number.isFinite(parsed) && parsed >= 0 ? parsed : 0;
    emit('update-payment', {
        id: row.id,
        method: 'points',
        amount: pts * pointValue.value,
    });
}

function applyMaxPointsForRow(row) {
    emit('update-payment', {
        id: row.id,
        method: 'points',
        amount: computeMaxPointsVndForRow(row),
    });
}

function handleRowAmountInput(row, rawValue) {
    emit('update-payment', {
        id: row.id,
        method: row.method,
        amount: parseMoney(rawValue),
    });
}
</script>
