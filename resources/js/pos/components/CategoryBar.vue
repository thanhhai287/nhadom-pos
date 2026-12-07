<template>
    <nav class="pos-category-bar" aria-label="Danh mục sản phẩm">
        <div class="pos-category-bar__list" role="tablist">
            <button
                type="button"
                role="tab"
                class="pos-btn pos-category-bar__item"
                :class="{ 'is-active': activeCategoryId === 0 }"
                :aria-selected="activeCategoryId === 0"
                @click="emit('select', null)"
            >
                Tất cả
            </button>

            <template v-if="loading">
                <div
                    v-for="index in 5"
                    :key="'cat-skel-' + index"
                    class="pos-category-bar__skeleton"
                    aria-hidden="true"
                >
                    <div class="pos-skeleton pos-skeleton--category"></div>
                </div>
            </template>

            <template v-else>
                <button
                    v-for="category in categories"
                    :key="category.id"
                    type="button"
                    role="tab"
                    class="pos-btn pos-category-bar__item"
                    :class="{ 'is-active': activeCategoryId === category.id }"
                    :aria-selected="activeCategoryId === category.id"
                    @click="emit('select', category)"
                >
                    {{ category.category_name }}
                </button>
            </template>
        </div>
    </nav>
</template>

<script setup>
defineProps({
    categories: {
        type: Array,
        default: () => [],
    },
    activeCategoryId: {
        type: Number,
        default: 0,
    },
    loading: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['select']);
</script>
