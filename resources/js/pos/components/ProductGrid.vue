<template>
    <section class="pos-product-grid-wrap" aria-label="Danh sách sản phẩm">
        <div v-if="error" class="pos-alert pos-alert--danger" role="alert">
            <span>{{ error }}</span>
            <button type="button" class="pos-btn pos-btn--outline-danger" @click="emit('retry')">
                Tải lại
            </button>
        </div>

        <div v-if="loading" class="pos-product-grid" aria-busy="true">
            <div v-for="index in 12" :key="'prod-skel-' + index" class="pos-product-card is-skeleton">
                <div class="pos-skeleton pos-skeleton--image"></div>
                <div class="pos-product-card__body">
                    <div class="pos-skeleton pos-skeleton--title"></div>
                    <div class="pos-skeleton pos-skeleton--meta"></div>
                </div>
            </div>
        </div>

        <div v-else-if="products.length === 0" class="pos-empty-state">
            <i class="bi bi-inbox pos-empty-state__icon" aria-hidden="true"></i>
            <p class="pos-empty-state__text">Không tìm thấy sản phẩm phù hợp</p>
        </div>

        <div v-else class="pos-product-grid">
            <ProductCard
                v-for="product in products"
                :key="product.id"
                :product="product"
                :cart-quantity="cartQuantities[product.id] || 0"
                @add="emit('select-product', $event)"
                @increase="emit('increase-product', $event)"
                @decrease="emit('decrease-product', $event)"
            />
        </div>
    </section>
</template>

<script setup>
import ProductCard from './ProductCard.vue';

defineProps({
    products: {
        type: Array,
        default: () => [],
    },
    loading: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
    cartQuantities: {
        type: Object,
        default: () => ({}),
    },
});

const emit = defineEmits(['select-product', 'increase-product', 'decrease-product', 'retry']);
</script>
