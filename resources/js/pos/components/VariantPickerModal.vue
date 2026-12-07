<template>
    <div
        v-if="product"
        class="pos-modal-backdrop"
        role="dialog"
        aria-modal="true"
        :aria-label="`Chọn biến thể cho ${product.product_name}`"
        @click.self="emit('close')"
    >
        <div class="pos-modal-drawer pos-variant-picker-modal">
            <header class="pos-modal-drawer__header">
                <div>
                    <h2 class="pos-modal-drawer__title">{{ product.product_name }}</h2>
                    <div class="pos-variant-picker__subtitle">
                        Chọn phân loại biến thể để thêm vào hóa đơn
                    </div>
                </div>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-modal-drawer__close"
                    aria-label="Đóng chọn biến thể"
                    @click="emit('close')"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>

            <div class="pos-modal-drawer__body">
                <div v-if="attributeGroups.length > 0" class="pos-variant-picker__filters">
                    <div
                        v-for="group in attributeGroups"
                        :key="group.name"
                        class="pos-variant-picker__filter-group"
                    >
                        <span class="pos-variant-picker__filter-label">{{ group.name }}:</span>
                        <div class="pos-variant-picker__filter-chips">
                            <button
                                type="button"
                                class="pos-btn pos-variant-filter-chip"
                                :class="{ 'is-active': !selectedAttributes[group.name] }"
                                @click="selectAttributeFilter(group.name, null)"
                            >
                                Tất cả
                            </button>
                            <button
                                v-for="val in group.values"
                                :key="val"
                                type="button"
                                class="pos-btn pos-variant-filter-chip"
                                :class="{ 'is-active': selectedAttributes[group.name] === val }"
                                @click="selectAttributeFilter(group.name, val)"
                            >
                                {{ val }}
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="filteredVariants.length === 0" class="pos-variant-picker__empty">
                    Không có biến thể nào phù hợp với bộ lọc đã chọn.
                </div>

                <div v-else class="pos-variant-picker__grid">
                    <button
                        v-for="variant in filteredVariants"
                        :key="variant.id"
                        type="button"
                        class="pos-btn pos-variant-chip"
                        :class="{ 'is-out-of-stock': variant.quantity <= 0 }"
                        @click="chooseVariant(variant)"
                    >
                        <div class="pos-variant-chip__top">
                            <strong class="pos-variant-chip__label">{{ variant.variant_label }}</strong>
                            <span class="pos-variant-chip__price">
                                {{ formatPrice(variant.effective_price ?? variant.price) }}
                            </span>
                        </div>
                        <div class="pos-variant-chip__meta">
                            <span class="pos-variant-chip__sku">{{ variant.sku }}</span>
                            <span
                                class="pos-variant-chip__stock"
                                :class="{ 'is-low': variant.quantity <= 0 }"
                            >
                                Tồn: {{ variant.quantity }}
                            </span>
                        </div>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { formatPrice } from '../composables/useMoney';

const props = defineProps({
    product: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close', 'select']);

const selectedAttributes = ref({});

watch(
    () => props.product,
    () => {
        selectedAttributes.value = {};
    }
);

const variantsList = computed(() =>
    props.product && Array.isArray(props.product.variants) ? props.product.variants : []
);

const attributeGroups = computed(() => {
    const map = new Map();
    for (const variant of variantsList.value) {
        if (!variant.attributes || typeof variant.attributes !== 'object') {
            continue;
        }
        for (const [attrName, attrVal] of Object.entries(variant.attributes)) {
            const cleanName = String(attrName || '').trim();
            const cleanVal = String(attrVal || '').trim();
            if (!cleanName || !cleanVal) {
                continue;
            }
            if (!map.has(cleanName)) {
                map.set(cleanName, new Set());
            }
            map.get(cleanName).add(cleanVal);
        }
    }

    const groups = [];
    for (const [name, valuesSet] of map.entries()) {
        if (valuesSet.size > 0) {
            groups.push({
                name,
                values: Array.from(valuesSet),
            });
        }
    }
    return groups;
});

const filteredVariants = computed(() => {
    return variantsList.value.filter((variant) => {
        for (const [attrName, wantedVal] of Object.entries(selectedAttributes.value)) {
            if (!wantedVal) {
                continue;
            }
            if (!variant.attributes || variant.attributes[attrName] !== wantedVal) {
                return false;
            }
        }
        return true;
    });
});

function selectAttributeFilter(attrName, val) {
    selectedAttributes.value = {
        ...selectedAttributes.value,
        [attrName]: val,
    };
}

function chooseVariant(variant) {
    if (!props.product || !variant) {
        return;
    }
    emit('select', {
        product: props.product,
        variant,
    });
}
</script>
