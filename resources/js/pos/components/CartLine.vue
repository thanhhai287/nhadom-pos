<template>
    <div
        class="pos-cart-line"
        :class="{ 'is-selected': selected }"
        @click="emit('select', item)"
    >
        <div class="pos-cart-line__header">
            <div class="pos-cart-line__title-wrap">
                <span class="pos-cart-line__name">{{ item.product_name }}</span>
                <span v-if="discountDescription" class="pos-cart-line__discount">
                    (Đã giảm giá {{ discountDescription }})
                </span>
            </div>
            <span class="pos-cart-line__subtotal">
                {{ formatPrice(item.product_price * item.quantity) }}
            </span>
        </div>

        <div v-if="item.isShowNote" class="pos-cart-line__note-wrap" @click.stop>
            <input
                type="text"
                class="pos-input pos-cart-line__note-input"
                placeholder="Nhập ghi chú dòng hàng..."
                :value="item.note"
                aria-label="Ghi chú dòng hàng"
                @input="emit('update-note', { item, note: $event.target.value })"
            >
        </div>
        <div v-else-if="item.note" class="pos-cart-line__note-preview">
            Ghi chú: {{ item.note }}
        </div>

        <div class="pos-cart-line__controls" @click.stop>
            <div class="pos-cart-line__tools">
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-cart-line__tool-btn is-danger"
                    :aria-label="`Xóa ${item.product_name}`"
                    @click="emit('remove', item)"
                >
                    <i class="bi bi-trash" aria-hidden="true"></i>
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-cart-line__tool-btn"
                    :class="{ 'is-active': item.isShowNote || Boolean(item.note) }"
                    :aria-label="`Ghi chú cho ${item.product_name}`"
                    @click="emit('toggle-note', item)"
                >
                    <i class="bi bi-pencil-square" aria-hidden="true"></i>
                </button>
            </div>

            <div class="pos-cart-line__stepper">
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-cart-line__step-btn"
                    :aria-label="`Giảm số lượng ${item.product_name}`"
                    @click="emit('decrease', item)"
                >
                    <i class="bi bi-dash-lg" aria-hidden="true"></i>
                </button>
                <input
                    type="text"
                    readonly
                    class="pos-cart-line__qty-input"
                    :value="item.quantity"
                    aria-label="Số lượng"
                >
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-cart-line__step-btn is-plus"
                    :aria-label="`Tăng số lượng ${item.product_name}`"
                    @click="emit('increase', item)"
                >
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                </button>
            </div>

            <span class="pos-cart-line__unit-price">
                {{ formatPrice(item.product_price) }}
            </span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { formatPrice } from '../composables/useMoney';

const props = defineProps({
    item: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['select', 'increase', 'decrease', 'remove', 'toggle-note', 'update-note']);

const discountDescription = computed(() => {
    if (Number(props.item.product_is_discount) !== 1) {
        return '';
    }
    if (Number(props.item.product_discount_percentage) > 0) {
        return `${props.item.product_discount_percentage}%`;
    }
    if (Number(props.item.product_discount_amount) > 0) {
        return formatPrice(props.item.product_discount_amount);
    }
    return '';
});
</script>
