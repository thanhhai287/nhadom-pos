<template>
    <article class="pos-product-card" :class="{ 'is-in-cart': cartQuantity > 0 }">
        <button
            type="button"
            class="pos-btn pos-product-card__trigger"
            :aria-label="`Thêm ${product.product_name} vào giỏ`"
            @click="emit('add', product)"
        >
            <div class="pos-product-card__media">
                <span
                    v-if="cartQuantity > 0"
                    class="pos-product-card__cart-badge"
                    aria-hidden="true"
                >
                    {{ cartQuantity }}
                </span>
                <span
                    v-if="hasVariants"
                    class="pos-product-card__variant-tag"
                >
                    {{ product.variants.length }} phân loại
                </span>
                <span
                    v-else-if="hasDiscount"
                    class="pos-product-card__discount-tag"
                >
                    Giảm
                </span>
                <img
                    :src="product.image || '/images/fallback_product_image.png'"
                    :alt="product.product_name"
                    class="pos-product-card__image"
                    loading="lazy"
                >
            </div>

            <div class="pos-product-card__body">
                <h3 class="pos-product-card__title">{{ product.product_name }}</h3>
                <div class="pos-product-card__price-row">
                    <span class="pos-product-card__price">
                        {{ formatPrice(product.product_price) }}
                    </span>
                </div>
                <div class="pos-product-card__meta">
                    <span v-if="product.product_code" class="pos-product-card__code">
                        {{ product.product_code }}
                    </span>
                    <span class="pos-product-card__stock" :class="{ 'is-low': product.quantity <= 0 }">
                        Tồn: {{ product.formatted_stock || product.quantity }}
                    </span>
                </div>
            </div>
        </button>

        <div v-if="cartQuantity > 0" class="pos-product-card__stepper" @click.stop>
            <button
                type="button"
                class="pos-btn pos-btn--icon pos-product-card__step-btn"
                :aria-label="`Giảm số lượng ${product.product_name}`"
                @click="emit('decrease', product)"
            >
                <i class="bi bi-dash-lg" aria-hidden="true"></i>
            </button>
            <span class="pos-product-card__qty" aria-live="polite">{{ cartQuantity }}</span>
            <button
                type="button"
                class="pos-btn pos-btn--icon pos-product-card__step-btn is-plus"
                :aria-label="`Tăng số lượng ${product.product_name}`"
                @click="emit('increase', product)"
            >
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
            </button>
        </div>
    </article>
</template>

<script setup>
import { computed } from 'vue';
import { formatPrice } from '../composables/useMoney';

const props = defineProps({
    product: {
        type: Object,
        required: true,
    },
    cartQuantity: {
        type: Number,
        default: 0,
    },
});

const emit = defineEmits(['add', 'increase', 'decrease']);

const hasVariants = computed(
    () => Array.isArray(props.product.variants) && props.product.variants.length > 0
);

const hasDiscount = computed(() => {
    return (
        Number(props.product.product_is_discount) === 1 &&
        (Number(props.product.product_discount_percentage) > 0 ||
            Number(props.product.product_discount_amount) > 0)
    );
});
</script>
