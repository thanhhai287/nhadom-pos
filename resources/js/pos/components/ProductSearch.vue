<template>
    <div ref="containerRef" class="pos-search-bar">
        <div class="pos-search-bar__row">
            <div class="pos-search-bar__field">
                <i class="bi bi-search pos-search-bar__icon" aria-hidden="true"></i>
                <input
                    ref="inputRef"
                    :value="modelValue"
                    type="search"
                    class="pos-search-bar__input"
                    placeholder="Tìm tên không dấu, mã SP, mã vạch (F2)..."
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    :aria-expanded="isDropdownVisible"
                    aria-label="Tìm sản phẩm"
                    @focus="handleFocus"
                    @input="handleInput"
                    @keydown="handleKeydown"
                >
                <button
                    v-if="modelValue"
                    type="button"
                    class="pos-btn pos-btn--icon pos-search-bar__clear"
                    aria-label="Xóa từ khóa tìm kiếm"
                    @click="handleClear"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <div class="pos-search-bar__actions">
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary pos-search-bar__action-btn"
                    aria-label="Quét mã vạch bằng camera"
                    title="Quét mã bằng camera"
                    @click="emit('open-camera')"
                >
                    <i class="bi bi-upc-scan" aria-hidden="true"></i>
                    <span class="pos-search-bar__action-label">Quét mã</span>
                </button>

                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-btn--secondary"
                    aria-label="Bảng phím tắt (?)"
                    title="Bảng phím tắt (?)"
                    @click="emit('open-shortcuts')"
                >
                    <span class="pos-search-bar__help-mark">?</span>
                </button>
            </div>
        </div>

        <div
            v-if="isDropdownVisible"
            class="pos-search-dropdown"
            role="listbox"
            aria-label="Gợi ý sản phẩm"
        >
            <div v-if="suggestions.length === 0" class="pos-search-dropdown__empty">
                Không tìm thấy sản phẩm khớp với "{{ modelValue }}"
            </div>

            <button
                v-for="(product, index) in suggestions"
                :key="product.id"
                type="button"
                role="option"
                class="pos-btn pos-search-dropdown__item"
                :class="{ 'is-highlighted': index === highlightedIndex }"
                :aria-selected="index === highlightedIndex"
                @mouseenter="highlightedIndex = index"
                @mousedown.prevent="chooseProduct(product)"
            >
                <div class="pos-search-dropdown__info">
                    <span class="pos-search-dropdown__name">{{ product.product_name }}</span>
                    <span class="pos-search-dropdown__meta">
                        <template v-if="product.product_code">Mã: {{ product.product_code }}</template>
                        <template v-if="product.product_barcode"> · Barcode: {{ product.product_barcode }}</template>
                        · Tồn: {{ product.quantity }}
                    </span>
                </div>
                <strong class="pos-search-dropdown__price">
                    {{ formatPrice(product.product_price) }}
                </strong>
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { formatPrice } from '../composables/useMoney';
import { searchProducts } from '../composables/useProductSearch';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    products: {
        type: Array,
        default: () => [],
    },
    autoFocus: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits([
    'update:modelValue',
    'select-product',
    'no-match',
    'clear',
    'open-camera',
    'open-shortcuts',
]);

const containerRef = ref(null);
const inputRef = ref(null);
const dropdownOpen = ref(false);
const highlightedIndex = ref(0);

const suggestions = computed(() => searchProducts(props.products, props.modelValue, 20));

const isDropdownVisible = computed(() => {
    return dropdownOpen.value && props.modelValue.trim().length > 0;
});

watch(suggestions, (nextList) => {
    if (highlightedIndex.value >= nextList.length) {
        highlightedIndex.value = 0;
    }
});

function focusInput() {
    if (inputRef.value) {
        inputRef.value.focus();
        if (typeof inputRef.value.select === 'function') {
            inputRef.value.select();
        }
    }
}

function closeDropdown() {
    dropdownOpen.value = false;
}

function handleFocus() {
    if (props.modelValue.trim().length > 0) {
        dropdownOpen.value = true;
    }
}

function handleInput(event) {
    const value = event.target.value;
    emit('update:modelValue', value);
    highlightedIndex.value = 0;
    dropdownOpen.value = value.trim().length > 0;
}

function chooseProduct(product) {
    if (!product) {
        return;
    }
    emit('select-product', product);
    emit('update:modelValue', '');
    dropdownOpen.value = false;
    highlightedIndex.value = 0;
    inputRef.value?.focus();
}

function handleKeydown(event) {
    if (event.key === 'ArrowDown') {
        if (suggestions.value.length > 0) {
            event.preventDefault();
            dropdownOpen.value = true;
            highlightedIndex.value = (highlightedIndex.value + 1) % suggestions.value.length;
        }
        return;
    }

    if (event.key === 'ArrowUp') {
        if (suggestions.value.length > 0) {
            event.preventDefault();
            dropdownOpen.value = true;
            highlightedIndex.value =
                (highlightedIndex.value - 1 + suggestions.value.length) % suggestions.value.length;
        }
        return;
    }

    if (event.key === 'Enter' && !event.ctrlKey && !event.altKey && !event.metaKey) {
        const query = props.modelValue.trim();
        if (!query) {
            return;
        }

        event.preventDefault();
        if (suggestions.value.length > 0) {
            const index = Math.min(highlightedIndex.value, suggestions.value.length - 1);
            chooseProduct(suggestions.value[Math.max(0, index)]);
        } else {
            emit('no-match', query);
        }
        return;
    }

    if (event.key === 'Escape' && isDropdownVisible.value) {
        event.preventDefault();
        event.stopPropagation();
        dropdownOpen.value = false;
    }
}

function handleClear() {
    emit('update:modelValue', '');
    dropdownOpen.value = false;
    highlightedIndex.value = 0;
    emit('clear');
    inputRef.value?.focus();
}

function handleClickOutside(event) {
    if (containerRef.value && !containerRef.value.contains(event.target)) {
        dropdownOpen.value = false;
    }
}

onMounted(() => {
    if (props.autoFocus) {
        focusInput();
    }
    if (typeof document !== 'undefined') {
        document.addEventListener('mousedown', handleClickOutside);
    }
});

onBeforeUnmount(() => {
    if (typeof document !== 'undefined') {
        document.removeEventListener('mousedown', handleClickOutside);
    }
});

defineExpose({
    focusInput,
    closeDropdown,
    isDropdownOpen: isDropdownVisible,
});
</script>
