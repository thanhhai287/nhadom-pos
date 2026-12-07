<template>
    <div
        v-if="open"
        class="pos-modal-backdrop pos-modal-backdrop--center"
        role="dialog"
        aria-modal="true"
        aria-label="Bảng phím tắt POS"
        @click.self="emit('close')"
    >
        <div class="pos-dialog pos-shortcut-modal">
            <header class="pos-dialog__header">
                <h2 class="pos-dialog__title">
                    <i class="bi bi-keyboard" aria-hidden="true"></i>
                    <span>Bảng tra cứu phím tắt</span>
                </h2>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-dialog__close"
                    aria-label="Đóng bảng phím tắt"
                    @click="emit('close')"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>

            <div class="pos-dialog__body">
                <div class="pos-shortcut-list">
                    <div
                        v-for="shortcut in shortcuts"
                        :key="shortcut.keys"
                        class="pos-shortcut-list__row"
                    >
                        <kbd class="pos-kbd">{{ shortcut.keys }}</kbd>
                        <span>{{ shortcut.description }}</span>
                    </div>
                </div>
            </div>

            <footer class="pos-dialog__footer">
                <button type="button" class="pos-btn pos-btn--primary" @click="emit('close')">
                    Đã hiểu (Esc)
                </button>
            </footer>
        </div>
    </div>
</template>

<script setup>
defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    shortcuts: {
        type: Array,
        default: () => [
            { keys: 'F2', description: 'Đưa con trỏ vào ô tìm kiếm sản phẩm' },
            { keys: '↑ / ↓ + Enter', description: 'Di chuyển và chọn sản phẩm trong gợi ý tìm kiếm' },
            { keys: 'F4', description: 'Đưa con trỏ vào ô tìm / chọn khách hàng' },
            { keys: 'F9 / Ctrl + Enter', description: 'Mở cửa sổ thanh toán hoặc xác nhận thanh toán' },
            { keys: 'Alt + T / Alt + N', description: 'Mở thêm tab hóa đơn mới (tối đa 10 hóa đơn)' },
            { keys: 'Alt + 1..9 / 0', description: 'Chuyển nhanh sang tab Hóa đơn 1..10' },
            { keys: '+ / -', description: 'Tăng / giảm số lượng dòng hàng đang chọn' },
            { keys: 'Delete', description: 'Xóa dòng hàng đang chọn khỏi giỏ' },
            { keys: 'Esc', description: 'Đóng hộp thoại, gợi ý hoặc cửa sổ đang mở' },
            { keys: '?', description: 'Mở / đóng bảng tra cứu phím tắt này' },
        ],
    },
});

const emit = defineEmits(['close']);
</script>
