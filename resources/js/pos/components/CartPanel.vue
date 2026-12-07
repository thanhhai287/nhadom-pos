<template>
    <aside class="pos-cart-panel" :class="{ 'is-mobile-open': mobileOpen }" aria-label="Giỏ hàng">
        <div class="pos-cart-panel__header">
            <div class="pos-cart-panel__title-group">
                <i class="bi bi-bag-check pos-cart-panel__title-icon" aria-hidden="true"></i>
                <h2 class="pos-cart-panel__title">{{ tabLabel || 'Giỏ hàng' }}</h2>
                <span class="pos-badge">{{ totalQuantity }}</span>
            </div>
            <button
                type="button"
                class="pos-btn pos-btn--icon pos-cart-panel__mobile-close"
                aria-label="Thu gọn giỏ hàng"
                @click="emit('close-mobile')"
            >
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
        </div>

        <slot name="customer"></slot>

        <div class="pos-cart-panel__body">
            <div v-if="items.length === 0" class="pos-cart-panel__empty">
                <i class="bi bi-cart3 pos-cart-panel__empty-icon" aria-hidden="true"></i>
                <p class="pos-cart-panel__empty-text">Chưa có sản phẩm trong giỏ hàng</p>
            </div>

            <div v-else class="pos-cart-panel__lines">
                <CartLine
                    v-for="item in items"
                    :key="item.line_key || item.id"
                    :item="item"
                    :selected="isLineSelected(item)"
                    :can-discount="canDiscount"
                    @select="emit('select-item', $event)"
                    @increase="emit('increase-item', $event)"
                    @decrease="emit('decrease-item', $event)"
                    @update-quantity="emit('update-quantity', $event)"
                    @change-unit="emit('change-unit', $event)"
                    @remove="emit('remove-item', $event)"
                    @toggle-note="emit('toggle-note', $event)"
                    @update-note="emit('update-note', $event)"
                    @toggle-discount="emit('toggle-discount', $event)"
                    @update-discount="emit('update-discount', $event)"
                />
            </div>
        </div>

        <div v-if="items.length > 0" class="pos-cart-panel__footer">
            <div v-if="canDiscount" class="pos-cart-panel__order-discount">
                <div class="pos-cart-panel__order-discount-row">
                    <label for="pos-order-discount-input" class="pos-cart-panel__order-discount-label">
                        Chiết khấu đơn
                    </label>
                    <div class="pos-discount-toggle" role="group" aria-label="Loại chiết khấu đơn">
                        <button
                            type="button"
                            class="pos-btn pos-discount-toggle__btn"
                            :class="{ 'is-active': orderDiscountType === 'amount' }"
                            @click="changeOrderDiscountType('amount')"
                        >
                            ₫
                        </button>
                        <button
                            type="button"
                            class="pos-btn pos-discount-toggle__btn"
                            :class="{ 'is-active': orderDiscountType === 'percent' }"
                            @click="changeOrderDiscountType('percent')"
                        >
                            %
                        </button>
                    </div>
                    <input
                        id="pos-order-discount-input"
                        type="text"
                        inputmode="numeric"
                        class="pos-input pos-cart-panel__order-discount-input"
                        :placeholder="orderDiscountType === 'percent' ? '0 - 100%' : 'Số tiền ₫'"
                        :value="formattedOrderDiscountInput"
                        aria-label="Chiết khấu toàn đơn"
                        @input="handleOrderDiscountInput($event.target.value)"
                    >
                </div>
                <div v-if="orderDiscountInvalid" class="pos-cart-panel__discount-error">
                    Chiết khấu đơn không được vượt quá tổng tiền hàng.
                </div>
            </div>

            <div class="pos-cart-panel__order-note">
                <input
                    type="text"
                    class="pos-input pos-cart-panel__order-note-input"
                    placeholder="Ghi chú đơn hàng..."
                    :value="orderNote"
                    aria-label="Ghi chú đơn hàng"
                    @input="emit('update:orderNote', $event.target.value)"
                >
            </div>

            <div v-if="orderDiscountAmount > 0" class="pos-cart-panel__sub-summary">
                <div class="pos-cart-panel__sub-row">
                    <span>Tạm tính</span>
                    <span>{{ formatPrice(resolvedItemsSubtotal) }}</span>
                </div>
                <div class="pos-cart-panel__sub-row is-discount">
                    <span>
                        <template v-if="isGroupDiscountApplied">
                            CK nhóm khách ({{ groupDiscountPercent }}%)
                        </template>
                        <template v-else>Chiết khấu đơn</template>
                    </span>
                    <span>-{{ formatPrice(orderDiscountAmount) }}</span>
                </div>
            </div>

            <div class="pos-cart-panel__summary">
                <span>Tổng {{ totalQuantity }} sản phẩm</span>
                <strong class="pos-cart-panel__total">{{ formatPrice(totalPrice) }}</strong>
            </div>

            <div class="pos-cart-panel__actions">
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary pos-cart-panel__copy-btn"
                    @click="emit('copy-receipt')"
                >
                    <i class="bi bi-camera" aria-hidden="true"></i>
                    <span>Sao chép ảnh HĐ</span>
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--primary pos-cart-panel__checkout-btn"
                    :disabled="orderDiscountInvalid"
                    @click="emit('open-checkout')"
                >
                    <span>Thanh toán</span>
                    <strong>{{ formatPrice(totalPrice) }}</strong>
                </button>
            </div>
        </div>
    </aside>
</template>

<script setup>
import { computed } from 'vue';
import { isDiscountInvalid } from '../composables/useCart';
import { formatNumber, formatPrice, parseMoney } from '../composables/useMoney';
import CartLine from './CartLine.vue';

const props = defineProps({
    tabLabel: {
        type: String,
        default: 'Giỏ hàng',
    },
    items: {
        type: Array,
        default: () => [],
    },
    selectedItemId: {
        type: [Number, String],
        default: null,
    },
    orderNote: {
        type: String,
        default: '',
    },
    orderDiscount: {
        type: Object,
        default: () => ({ type: 'amount', value: 0 }),
    },
    itemsSubtotal: {
        type: Number,
        default: null,
    },
    orderDiscountAmount: {
        type: Number,
        default: 0,
    },
    groupDiscountPercent: {
        type: Number,
        default: 0,
    },
    isGroupDiscountApplied: {
        type: Boolean,
        default: false,
    },
    totalQuantity: {
        type: Number,
        default: 0,
    },
    totalPrice: {
        type: Number,
        default: 0,
    },
    canDiscount: {
        type: Boolean,
        default: false,
    },
    mobileOpen: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'select-item',
    'increase-item',
    'decrease-item',
    'update-quantity',
    'change-unit',
    'remove-item',
    'toggle-note',
    'update-note',
    'toggle-discount',
    'update-discount',
    'update:orderNote',
    'update:orderDiscount',
    'open-checkout',
    'copy-receipt',
    'close-mobile',
]);

function isLineSelected(item) {
    if (props.selectedItemId === null || props.selectedItemId === undefined) {
        return false;
    }
    if (typeof props.selectedItemId === 'string' && item.line_key) {
        return props.selectedItemId === item.line_key;
    }
    return props.selectedItemId === item.id;
}

const resolvedItemsSubtotal = computed(() =>
    props.itemsSubtotal !== null && props.itemsSubtotal !== undefined
        ? props.itemsSubtotal
        : props.totalPrice + props.orderDiscountAmount
);

const orderDiscountType = computed(() =>
    props.orderDiscount?.type === 'percent' ? 'percent' : 'amount'
);

const orderDiscountValue = computed(() => Number(props.orderDiscount?.value) || 0);

const orderDiscountInvalid = computed(
    () => props.canDiscount && isDiscountInvalid(resolvedItemsSubtotal.value, props.orderDiscount)
);

const formattedOrderDiscountInput = computed(() => {
    if (orderDiscountValue.value <= 0) {
        return '';
    }
    if (orderDiscountType.value === 'percent') {
        return String(orderDiscountValue.value);
    }
    return formatNumber(orderDiscountValue.value);
});

function changeOrderDiscountType(type) {
    emit('update:orderDiscount', {
        type,
        value: 0,
    });
}

function handleOrderDiscountInput(rawInput) {
    if (orderDiscountType.value === 'percent') {
        const cleaned = String(rawInput ?? '').replace(/[^0-9.]/g, '');
        const numeric = cleaned === '' ? 0 : Number.parseFloat(cleaned);
        emit('update:orderDiscount', {
            type: 'percent',
            value: Number.isFinite(numeric) && numeric >= 0 ? numeric : 0,
        });
        return;
    }

    emit('update:orderDiscount', {
        type: 'amount',
        value: parseMoney(rawInput),
    });
}
</script>
