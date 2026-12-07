<template>
    <div class="pos-tabs-bar" role="tablist" aria-label="Danh sách hóa đơn đang mở">
        <div class="pos-tabs-bar__scroll">
            <div
                v-for="(tab, index) in tabs"
                :key="tab.id"
                class="pos-tabs-bar__tab"
                :class="{ 'is-active': tab.id === activeTabId }"
            >
                <button
                    type="button"
                    role="tab"
                    class="pos-btn pos-tabs-bar__select"
                    :aria-selected="tab.id === activeTabId"
                    :title="`${tab.label} (Alt+${index < 9 ? index + 1 : 0})`"
                    @click="emit('switch-tab', tab.id)"
                >
                    <span class="pos-tabs-bar__label">{{ tab.label }}</span>
                    <span v-if="countItems(tab) > 0" class="pos-badge pos-tabs-bar__badge">
                        {{ countItems(tab) }}
                    </span>
                </button>

                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-tabs-bar__close"
                    :aria-label="`Đóng ${tab.label}`"
                    title="Đóng hóa đơn"
                    @click.stop="emit('close-tab', tab.id)"
                >
                    <i class="bi bi-x" aria-hidden="true"></i>
                </button>
            </div>

            <button
                type="button"
                class="pos-btn pos-btn--icon pos-tabs-bar__add"
                :disabled="!canAddTab"
                aria-label="Mở hóa đơn mới (Alt+T)"
                title="Mở hóa đơn mới (Alt+T)"
                @click="emit('add-tab')"
            >
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
            </button>
        </div>

        <div v-if="$slots.actions" class="pos-tabs-bar__actions">
            <slot name="actions"></slot>
        </div>
    </div>
</template>

<script setup>
defineProps({
    tabs: {
        type: Array,
        default: () => [],
    },
    activeTabId: {
        type: String,
        default: '',
    },
    canAddTab: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['switch-tab', 'add-tab', 'close-tab']);

function countItems(tab) {
    if (!tab || !Array.isArray(tab.items)) {
        return 0;
    }
    return tab.items.reduce((sum, item) => sum + (Number(item.quantity) || 0), 0);
}
</script>
