<template>
    <div class="pos-search-bar">
        <div class="pos-search-bar__field">
            <i class="bi bi-search pos-search-bar__icon" aria-hidden="true"></i>
            <input
                ref="inputRef"
                :value="modelValue"
                type="search"
                class="pos-search-bar__input"
                placeholder="Tìm sản phẩm theo tên hoặc mã..."
                autocomplete="off"
                aria-label="Tìm sản phẩm"
                @input="emit('update:modelValue', $event.target.value)"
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
    </div>
</template>

<script setup>
import { ref } from 'vue';

defineProps({
    modelValue: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue', 'clear']);

const inputRef = ref(null);

function focusInput() {
    inputRef.value?.focus();
}

function handleClear() {
    emit('update:modelValue', '');
    emit('clear');
    focusInput();
}

defineExpose({
    focusInput,
});
</script>
