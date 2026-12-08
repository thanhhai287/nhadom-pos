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

                <div
                    v-for="(gift, gIdx) in giftItems"
                    :key="`gift-${gift.promotion_id}-${gift.product_id}-${gIdx}`"
                    class="pos-cart-gift-line"
                >
                    <div class="pos-cart-gift-line__info">
                        <span class="pos-cart-gift-line__badge">🎁 Quà tặng</span>
                        <span class="pos-cart-gift-line__name">{{ gift.product_name }}</span>
                        <span class="pos-cart-gift-line__promo">({{ gift.promotion_name }})</span>
                    </div>
                    <div class="pos-cart-gift-line__meta">
                        <span class="pos-cart-gift-line__qty">
                            SL: <strong>{{ gift.quantity }}</strong>{{ gift.unit_name ? ' ' + gift.unit_name : '' }}
                        </span>
                        <span v-if="Number(gift.market_unit_price) > 0" class="pos-cart-gift-line__old-price">
                            {{ formatPrice(gift.market_unit_price * gift.quantity) }}
                        </span>
                        <strong class="pos-cart-gift-line__free">0 ₫</strong>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="items.length > 0" class="pos-cart-panel__footer">
            <div v-if="eligiblePromotions.length > 0" class="pos-cart-promotions" aria-label="Khuyến mãi khả dụng">
                <div class="pos-cart-promotions__header">
                    <span class="pos-cart-promotions__title">
                        🎁 Khuyến mãi ({{ appliedPromotions.length }}/{{ eligiblePromotions.length }})
                    </span>
                </div>
                <div class="pos-cart-promotions__list">
                    <button
                        v-for="promo in eligiblePromotions"
                        :key="promo.id"
                        type="button"
                        class="pos-btn pos-cart-promotions__item"
                        :class="{ 'is-applied': isPromoApplied(promo.id) }"
                        @click="emit('toggle-promotion', promo.id)"
                    >
                        <span class="pos-cart-promotions__item-name">
                            <i
                                class="bi"
                                :class="isPromoApplied(promo.id) ? 'bi-check-circle-fill' : 'bi-circle'"
                                aria-hidden="true"
                            ></i>
                            <span>🎁 {{ promo.name }}</span>
                        </span>
                        <strong class="pos-cart-promotions__item-benefit">
                            <template v-if="promo.type === 'buy_x_get_y'">
                                Tặng quà 0 ₫
                            </template>
                            <template v-else>
                                -{{ formatPrice(appliedDiscountOf(promo)) }}
                            </template>
                        </strong>
                    </button>
                </div>
            </div>

            <div class="pos-cart-voucher">
                <div v-if="!appliedVoucher" class="pos-cart-voucher__form">
                    <input
                        id="pos-voucher-code-input"
                        v-model="voucherInput"
                        type="text"
                        class="pos-input pos-cart-voucher__input"
                        placeholder="Nhập mã giảm giá (Voucher)..."
                        autocomplete="off"
                        aria-label="Mã giảm giá Voucher"
                        :disabled="isApplyingVoucher"
                        @keydown.enter.prevent="submitVoucherCode"
                    >
                    <button
                        type="button"
                        class="pos-btn pos-btn--outline-accent pos-cart-voucher__apply-btn"
                        :disabled="isApplyingVoucher || !voucherInput.trim()"
                        @click="submitVoucherCode"
                    >
                        <span v-if="isApplyingVoucher" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                        <span>{{ isApplyingVoucher ? 'Đang kiểm...' : 'Áp dụng' }}</span>
                    </button>
                </div>

                <div v-else class="pos-cart-voucher__chip">
                    <div class="pos-cart-voucher__chip-main">
                        <span class="pos-cart-voucher__code">🏷️ {{ appliedVoucher.code }}</span>
                        <span class="pos-cart-voucher__name">{{ appliedVoucher.name }}</span>
                    </div>
                    <div class="pos-cart-voucher__chip-right">
                        <strong v-if="!isVoucherBelowMinOrder" class="pos-cart-voucher__amount">
                            -{{ formatPrice(voucherDiscountAmount) }}
                        </strong>
                        <button
                            type="button"
                            class="pos-btn pos-btn--icon pos-cart-voucher__remove-btn"
                            aria-label="Gỡ mã giảm giá"
                            title="Gỡ mã giảm giá"
                            @click="handleRemoveVoucher"
                        >
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <div v-if="appliedVoucher && isVoucherBelowMinOrder" class="pos-cart-voucher__warning">
                    Đơn hàng chưa đạt tối thiểu {{ formatPrice(appliedVoucher.min_order_amount) }} để áp dụng mã {{ appliedVoucher.code }}.
                </div>
                <div v-if="voucherError" class="pos-cart-voucher__error" role="alert">
                    {{ voucherError }}
                </div>
            </div>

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
                        :inputmode="orderDiscountType === 'percent' ? 'decimal' : 'numeric'"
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

            <div v-if="orderDiscountAmount > 0 || promotionDiscountAmount > 0 || voucherDiscountAmount > 0" class="pos-cart-panel__sub-summary">
                <div class="pos-cart-panel__sub-row">
                    <span>Tạm tính</span>
                    <span>{{ formatPrice(resolvedItemsSubtotal) }}</span>
                </div>
                <div v-if="orderDiscountAmount > 0" class="pos-cart-panel__sub-row is-discount">
                    <span>
                        <template v-if="isGroupDiscountApplied">
                            CK nhóm khách ({{ groupDiscountPercent }}%)
                        </template>
                        <template v-else>Chiết khấu đơn</template>
                    </span>
                    <span>-{{ formatPrice(orderDiscountAmount) }}</span>
                </div>
                <div v-if="promotionDiscountAmount > 0" class="pos-cart-panel__sub-row is-discount pos-cart-panel__promo-row">
                    <span>🎁 Khuyến mãi</span>
                    <span>-{{ formatPrice(promotionDiscountAmount) }}</span>
                </div>
                <div v-if="voucherDiscountAmount > 0 && appliedVoucher" class="pos-cart-panel__sub-row is-discount pos-cart-panel__voucher-row">
                    <span>🏷️ Voucher ({{ appliedVoucher.code }})</span>
                    <span>-{{ formatPrice(voucherDiscountAmount) }}</span>
                </div>
            </div>

            <div class="pos-cart-panel__summary">
                <div class="pos-cart-panel__summary-meta">
                    <span class="pos-cart-panel__summary-label">Tổng phải trả</span>
                    <span class="pos-cart-panel__summary-count">Tổng {{ totalQuantity }} sản phẩm</span>
                </div>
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
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    <span>THANH TOÁN (F9)</span>
                </button>
            </div>
        </div>
    </aside>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { isDiscountInvalid } from '../composables/useCart';
import { formatNumber, formatPrice, parseMoney, parsePercentInput } from '../composables/useMoney';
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
    eligiblePromotions: {
        type: Array,
        default: () => [],
    },
    appliedPromotions: {
        type: Array,
        default: () => [],
    },
    promotionDiscountAmount: {
        type: Number,
        default: 0,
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
    isVoucherBelowMinOrder: {
        type: Boolean,
        default: false,
    },
    isApplyingVoucher: {
        type: Boolean,
        default: false,
    },
    voucherError: {
        type: String,
        default: '',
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
    'toggle-promotion',
    'apply-voucher',
    'remove-voucher',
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
        : props.totalPrice + props.orderDiscountAmount + props.promotionDiscountAmount + props.voucherDiscountAmount
);

const voucherInput = ref('');

watch(
    () => props.appliedVoucher?.code,
    (nextCode) => {
        if (nextCode) {
            voucherInput.value = '';
        }
    }
);

function submitVoucherCode() {
    const trimmed = voucherInput.value.trim();
    if (!trimmed) {
        return;
    }
    emit('apply-voucher', trimmed);
}

function handleRemoveVoucher() {
    voucherInput.value = '';
    emit('remove-voucher');
}

const appliedPromoMap = computed(() => {
    const map = new Map();
    for (const p of props.appliedPromotions || []) {
        if (p && p.id) {
            map.set(Number(p.id), p);
        }
    }
    return map;
});

function isPromoApplied(promoId) {
    return appliedPromoMap.value.has(Number(promoId));
}

function appliedDiscountOf(promo) {
    const applied = appliedPromoMap.value.get(Number(promo.id));
    return applied ? applied.discount_amount : promo.discount_amount;
}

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
        const numeric = parsePercentInput(rawInput);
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
