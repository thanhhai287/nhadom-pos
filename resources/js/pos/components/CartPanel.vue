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
                    :key="item.id"
                    :item="item"
                    :selected="selectedItemId === item.id"
                    @select="emit('select-item', $event)"
                    @increase="emit('increase-item', $event)"
                    @decrease="emit('decrease-item', $event)"
                    @remove="emit('remove-item', $event)"
                    @toggle-note="emit('toggle-note', $event)"
                    @update-note="emit('update-note', $event)"
                />
            </div>
        </div>

        <div v-if="items.length > 0" class="pos-cart-panel__footer">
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
import { formatPrice } from '../composables/useMoney';
import CartLine from './CartLine.vue';

defineProps({
    tabLabel: {
        type: String,
        default: 'Giỏ hàng',
    },
    items: {
        type: Array,
        default: () => [],
    },
    selectedItemId: {
        type: Number,
        default: null,
    },
    orderNote: {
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
    mobileOpen: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'select-item',
    'increase-item',
    'decrease-item',
    'remove-item',
    'toggle-note',
    'update-note',
    'update:orderNote',
    'open-checkout',
    'copy-receipt',
    'close-mobile',
]);
</script>
