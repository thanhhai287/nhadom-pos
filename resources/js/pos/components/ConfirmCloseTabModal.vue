<template>
    <div
        v-if="tab"
        class="pos-modal-backdrop pos-modal-backdrop--center"
        role="dialog"
        aria-modal="true"
        :aria-label="`Xác nhận đóng ${tab.label}`"
        @click.self="emit('cancel')"
    >
        <div class="pos-dialog pos-confirm-modal">
            <header class="pos-dialog__header pos-dialog__header--danger">
                <h2 class="pos-dialog__title">
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <span>Đóng {{ tab.label }}?</span>
                </h2>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-dialog__close"
                    aria-label="Hủy đóng hóa đơn"
                    @click="emit('cancel')"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>

            <div class="pos-dialog__body">
                <p class="pos-confirm-modal__text">
                    <strong>{{ tab.label }}</strong> đang có
                    <strong>{{ itemCount }} sản phẩm</strong> chưa thanh toán.
                    Bạn có chắc chắn muốn đóng và xóa các mặt hàng trong hóa đơn này không?
                </p>
            </div>

            <footer class="pos-dialog__footer">
                <button type="button" class="pos-btn pos-btn--secondary" @click="emit('cancel')">
                    Giữ lại (Esc)
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--danger pos-confirm-modal__confirm"
                    @click="emit('confirm')"
                >
                    Đóng hóa đơn
                </button>
            </footer>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    tab: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['confirm', 'cancel']);

const itemCount = computed(() => {
    if (!props.tab || !Array.isArray(props.tab.items)) {
        return 0;
    }
    return props.tab.items.reduce((sum, item) => sum + (Number(item.quantity) || 0), 0);
});
</script>
