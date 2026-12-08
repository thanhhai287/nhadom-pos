<template>
    <div
        class="pos-cart-line"
        :class="{ 'is-selected': selected }"
        @click="emit('select', item)"
    >
        <div class="pos-cart-line__header">
            <div class="pos-cart-line__title-wrap">
                <span class="pos-cart-line__name">{{ item.product_name }}</span>
                <div
                    v-if="item.variant_label || hasMultipleUnits || item.unit_name || item.unit || item.is_wholesale || catalogDiscountDescription"
                    class="pos-cart-line__meta-tags"
                >
                    <span v-if="item.variant_label" class="pos-cart-line__variant-badge">
                        {{ item.variant_label }}
                    </span>
                    <select
                        v-if="hasMultipleUnits"
                        class="pos-input pos-cart-line__unit-select"
                        :value="item.product_unit_id"
                        :aria-label="`Đơn vị tính cho ${item.product_name}`"
                        @click.stop
                        @change="handleUnitChange($event.target.value)"
                    >
                        <option
                            v-for="unitOpt in item.units"
                            :key="unitOpt.id"
                            :value="unitOpt.id"
                        >
                            {{ unitOpt.unit_name }}{{ unitOpt.ratio > 1 ? ` (x${unitOpt.ratio})` : '' }}
                        </option>
                    </select>
                    <span v-else-if="item.unit_name || item.unit" class="pos-cart-line__unit-tag">
                        {{ item.unit_name || item.unit }}
                    </span>
                    <span
                        v-if="item.is_wholesale"
                        class="pos-cart-line__wholesale-badge"
                        :title="item.price_list_name || 'Đang áp dụng bảng giá sỉ'"
                    >
                        Giá sỉ
                    </span>
                    <span v-else-if="catalogDiscountDescription" class="pos-cart-line__discount">
                        (Đã giảm giá {{ catalogDiscountDescription }})
                    </span>
                </div>
            </div>
            <div class="pos-cart-line__subtotal-wrap">
                <span v-if="manualLineDiscountAmount > 0" class="pos-cart-line__subtotal-old">
                    {{ formatPrice(lineGross) }}
                </span>
                <span class="pos-cart-line__subtotal">
                    {{ formatPrice(lineSubtotal) }}
                </span>
            </div>
        </div>

        <div
            v-if="canDiscount && (item.isShowDiscount || manualDiscountValue > 0)"
            class="pos-cart-line__discount-editor"
            @click.stop
        >
            <span class="pos-cart-line__discount-label">CK dòng:</span>
            <div class="pos-discount-toggle" role="group" aria-label="Loại chiết khấu dòng">
                <button
                    type="button"
                    class="pos-btn pos-discount-toggle__btn"
                    :class="{ 'is-active': manualDiscountType === 'amount' }"
                    @click="changeDiscountType('amount')"
                >
                    ₫
                </button>
                <button
                    type="button"
                    class="pos-btn pos-discount-toggle__btn"
                    :class="{ 'is-active': manualDiscountType === 'percent' }"
                    @click="changeDiscountType('percent')"
                >
                    %
                </button>
            </div>
            <input
                type="text"
                :inputmode="manualDiscountType === 'percent' ? 'decimal' : 'numeric'"
                class="pos-input pos-cart-line__discount-input"
                :placeholder="manualDiscountType === 'percent' ? '0 - 100%' : 'Số tiền ₫'"
                :value="formattedDiscountInput"
                aria-label="Giá trị chiết khấu dòng"
                @input="handleDiscountValueInput($event.target.value)"
            >
            <span v-if="lineDiscountInvalid" class="pos-cart-line__discount-error">
                Vượt giới hạn
            </span>
            <span v-else-if="manualLineDiscountAmount > 0" class="pos-cart-line__discount-saved">
                -{{ formatPrice(manualLineDiscountAmount) }}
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
                <button
                    v-if="canDiscount"
                    type="button"
                    class="pos-btn pos-btn--icon pos-cart-line__tool-btn pos-cart-line__discount-btn"
                    :class="{ 'is-active': item.isShowDiscount || manualDiscountValue > 0 }"
                    :aria-label="`Chiết khấu cho ${item.product_name}`"
                    title="Chiết khấu dòng"
                    @click="emit('toggle-discount', item)"
                >
                    <i class="bi bi-tag" aria-hidden="true"></i>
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
                    type="number"
                    min="1"
                    step="1"
                    class="pos-cart-line__qty-input"
                    :value="item.quantity"
                    aria-label="Số lượng"
                    @change="handleQuantityChange($event.target.value)"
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
                <span
                    v-if="item.is_wholesale && Number(item.retail_price) > Number(item.product_price)"
                    class="pos-cart-line__retail-old"
                >
                    {{ formatPrice(item.retail_price) }}
                </span>
                {{ formatPrice(item.product_price) }}
            </span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import {
    calculateDiscountAmount,
    calculateLineGross,
    calculateLineSubtotal,
    isDiscountInvalid,
} from '../composables/useCart';
import { formatNumber, formatPrice, parseMoney, parsePercentInput } from '../composables/useMoney';

const props = defineProps({
    item: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
    canDiscount: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'select',
    'increase',
    'decrease',
    'update-quantity',
    'change-unit',
    'remove',
    'toggle-note',
    'update-note',
    'toggle-discount',
    'update-discount',
]);

const hasMultipleUnits = computed(
    () => Array.isArray(props.item.units) && props.item.units.length > 1
);

const lineGross = computed(() => calculateLineGross(props.item));
const manualDiscountType = computed(() =>
    props.item.discount?.type === 'percent' ? 'percent' : 'amount'
);
const manualDiscountValue = computed(() => Number(props.item.discount?.value) || 0);
const manualLineDiscountAmount = computed(() =>
    props.canDiscount ? calculateDiscountAmount(lineGross.value, props.item.discount) : 0
);
const lineSubtotal = computed(() =>
    props.canDiscount ? calculateLineSubtotal(props.item) : lineGross.value
);
const lineDiscountInvalid = computed(() =>
    props.canDiscount && isDiscountInvalid(lineGross.value, props.item.discount)
);

const formattedDiscountInput = computed(() => {
    if (manualDiscountValue.value <= 0) {
        return '';
    }
    if (manualDiscountType.value === 'percent') {
        return String(manualDiscountValue.value);
    }
    return formatNumber(manualDiscountValue.value);
});

const catalogDiscountDescription = computed(() => {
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

function handleQuantityChange(rawValue) {
    const parsed = Number.parseInt(rawValue, 10);
    const nextQty = Number.isFinite(parsed) && parsed > 0 ? parsed : 1;
    emit('update-quantity', { item: props.item, quantity: nextQty });
}

function handleUnitChange(rawUnitId) {
    const parsedId = Number.parseInt(rawUnitId, 10);
    if (Number.isFinite(parsedId) && parsedId > 0) {
        emit('change-unit', { item: props.item, unitId: parsedId });
    }
}

function changeDiscountType(type) {
    emit('update-discount', {
        item: props.item,
        discount: {
            type,
            value: 0,
        },
    });
}

function handleDiscountValueInput(rawInput) {
    if (manualDiscountType.value === 'percent') {
        const numeric = parsePercentInput(rawInput);
        emit('update-discount', {
            item: props.item,
            discount: {
                type: 'percent',
                value: Number.isFinite(numeric) && numeric >= 0 ? numeric : 0,
            },
        });
        return;
    }

    emit('update-discount', {
        item: props.item,
        discount: {
            type: 'amount',
            value: parseMoney(rawInput),
        },
    });
}
</script>
