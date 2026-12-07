<template>
    <div ref="containerRef" class="pos-customer-picker">
        <div class="pos-customer-picker__selected">
            <div class="pos-customer-picker__badge">
                <i class="bi bi-person-badge pos-customer-picker__badge-icon" aria-hidden="true"></i>
                <div class="pos-customer-picker__badge-info">
                    <span class="pos-customer-picker__badge-name">
                        {{ selectedCustomer.customer_name || 'Khách lẻ' }}
                    </span>
                    <span
                        v-if="selectedCustomer.customer_phone"
                        class="pos-customer-picker__badge-phone"
                    >
                        {{ selectedCustomer.customer_phone }}
                    </span>
                </div>
            </div>

            <button
                v-if="isCustomCustomer"
                type="button"
                class="pos-btn pos-btn--icon pos-customer-picker__reset"
                aria-label="Đặt lại về Khách lẻ"
                title="Đặt lại về Khách lẻ"
                @click="emit('reset')"
            >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>

        <div v-if="isCustomCustomer" class="pos-customer-picker__loyalty">
            <span v-if="selectedGroupName" class="pos-customer-picker__group-tag">
                <i class="bi bi-award-fill" aria-hidden="true"></i>
                {{ selectedGroupName }}
                <template v-if="selectedGroupDiscountPercent > 0">
                    (-{{ selectedGroupDiscountPercent }}%)
                </template>
            </span>
            <span class="pos-customer-picker__points-tag">
                <i class="bi bi-stars" aria-hidden="true"></i>
                Điểm tích lũy: <strong>{{ formatNumber(selectedPoints) }} điểm</strong>
            </span>
        </div>

        <div
            v-if="isCustomCustomer && (selectedDebtAmount > 0 || isSelectedCustomerOverLimit)"
            class="pos-customer-picker__debt"
            :class="isSelectedCustomerOverLimit ? (selectedCreditMode === 'block' ? 'is-danger' : 'is-warning') : ''"
        >
            <span>
                Công nợ: <strong>{{ formatPrice(selectedDebtAmount) }}</strong>
                <template v-if="selectedCreditLimitAmount !== null">
                    / Hạn mức: {{ formatPrice(selectedCreditLimitAmount) }}
                </template>
            </span>
            <span v-if="selectedIsOverdue" class="pos-customer-picker__debt-tag">
                Quá hạn {{ selectedOldestDebtDays }} ngày
            </span>
            <span v-else-if="isSelectedAmountOverLimit" class="pos-customer-picker__debt-tag">
                Vượt hạn mức
            </span>
        </div>

        <div class="pos-customer-picker__search-row">
            <div class="pos-customer-picker__field">
                <i class="bi bi-search pos-customer-picker__icon" aria-hidden="true"></i>
                <input
                    id="pos-customer-search-input"
                    ref="inputRef"
                    v-model="query"
                    type="search"
                    class="pos-input pos-customer-picker__input"
                    placeholder="Tìm SĐT hoặc tên khách (F4)..."
                    autocomplete="off"
                    aria-label="Tìm khách hàng"
                    @focus="handleFocus"
                    @input="handleInput"
                    @keydown="handleKeydown"
                >
            </div>

            <button
                type="button"
                class="pos-btn pos-btn--secondary pos-customer-picker__add-btn"
                aria-label="Thêm khách hàng mới"
                title="Thêm khách hàng mới"
                @click="openQuickCreate"
            >
                <i class="bi bi-person-plus" aria-hidden="true"></i>
                <span>+ Thêm khách</span>
            </button>
        </div>

        <div
            v-if="dropdownOpen"
            class="pos-customer-dropdown"
            role="listbox"
            aria-label="Kết quả tìm khách hàng"
        >
            <div v-if="isLoading" class="pos-customer-dropdown__status">
                Đang tìm khách hàng...
            </div>

            <template v-else>
                <div v-if="results.length === 0" class="pos-customer-dropdown__empty">
                    <span>Không tìm thấy khách hàng phù hợp.</span>
                </div>

                <button
                    v-for="(entry, index) in results"
                    :key="entry.id"
                    type="button"
                    role="option"
                    class="pos-btn pos-customer-dropdown__item"
                    :class="{ 'is-highlighted': index === highlightedIndex }"
                    :aria-selected="index === highlightedIndex"
                    @mouseenter="highlightedIndex = index"
                    @mousedown.prevent="chooseCustomer(entry)"
                >
                    <div class="pos-customer-dropdown__info">
                        <span class="pos-customer-dropdown__name">
                            {{ entry.customer_name }}
                            <span v-if="entry.customer_group_name" class="pos-customer-dropdown__group">
                                {{ entry.customer_group_name }}
                            </span>
                        </span>
                        <span v-if="entry.full_address" class="pos-customer-dropdown__addr">
                            {{ entry.full_address }}
                        </span>
                        <span v-if="Number(entry.points) > 0" class="pos-customer-dropdown__points">
                            Điểm: {{ formatNumber(Number(entry.points)) }} điểm
                        </span>
                        <span v-if="Number(entry.debt_amount) > 0" class="pos-customer-dropdown__debt">
                            Đang nợ: {{ formatPrice(Number(entry.debt_amount)) }}
                        </span>
                    </div>
                    <span v-if="entry.customer_phone" class="pos-customer-dropdown__phone">
                        {{ entry.customer_phone }}
                    </span>
                </button>

                <button
                    type="button"
                    class="pos-btn pos-btn--outline-accent pos-customer-dropdown__create"
                    @mousedown.prevent="openQuickCreate"
                >
                    <i class="bi bi-plus-circle" aria-hidden="true"></i>
                    <span>+ Thêm khách hàng mới</span>
                </button>
            </template>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { searchPosCustomers } from '../api';
import { formatNumber, formatPrice } from '../composables/useMoney';
import { DEFAULT_WALK_IN_CUSTOMER } from '../composables/useOrderTabs';

const props = defineProps({
    customer: {
        type: Object,
        default: () => ({ ...DEFAULT_WALK_IN_CUSTOMER }),
    },
    customersUrl: {
        type: String,
        default: '/app/pos/customers',
    },
});

const emit = defineEmits(['select', 'reset', 'open-create']);

const containerRef = ref(null);
const inputRef = ref(null);
const query = ref('');
const results = ref([]);
const isLoading = ref(false);
const dropdownOpen = ref(false);
const highlightedIndex = ref(0);

let debounceTimer = null;
let searchToken = 0;

const selectedCustomer = computed(() => props.customer || DEFAULT_WALK_IN_CUSTOMER);
const isCustomCustomer = computed(() => Number(selectedCustomer.value?.id || 1) !== 1);
const selectedGroupName = computed(() => selectedCustomer.value?.customer_group_name || '');
const selectedGroupDiscountPercent = computed(() =>
    Math.max(0, Math.min(100, Number.parseInt(selectedCustomer.value?.customer_group_discount_percent, 10) || 0))
);
const selectedPoints = computed(() =>
    Math.max(0, Number.parseInt(selectedCustomer.value?.points, 10) || 0)
);
const selectedDebtAmount = computed(() => Math.max(0, Math.round(Number(selectedCustomer.value?.debt_amount) || 0)));
const selectedCreditLimitAmount = computed(() => {
    const raw = selectedCustomer.value?.credit_limit_amount;
    return raw !== null && raw !== undefined && raw !== '' ? Math.round(Number(raw)) : null;
});
const selectedCreditMode = computed(() =>
    selectedCustomer.value?.credit_limit_mode === 'warn' ? 'warn' : 'block'
);
const selectedOldestDebtDays = computed(() =>
    Math.max(0, Math.round(Number(selectedCustomer.value?.oldest_debt_days) || 0))
);
const selectedIsOverdue = computed(() => {
    if (selectedCustomer.value?.is_overdue) {
        return true;
    }
    const maxDays = selectedCustomer.value?.credit_limit_days;
    if (maxDays === null || maxDays === undefined || maxDays === '') {
        return false;
    }
    return selectedDebtAmount.value > 0 && selectedOldestDebtDays.value > Number(maxDays);
});
const isSelectedAmountOverLimit = computed(
    () => selectedCreditLimitAmount.value !== null && selectedDebtAmount.value > selectedCreditLimitAmount.value
);
const isSelectedCustomerOverLimit = computed(
    () => selectedIsOverdue.value || isSelectedAmountOverLimit.value
);

async function runSearch(term) {
    const currentToken = ++searchToken;
    isLoading.value = true;

    try {
        const list = await searchPosCustomers(term, props.customersUrl);
        if (currentToken !== searchToken) {
            return;
        }
        results.value = list;
        highlightedIndex.value = 0;
    } catch (error) {
        if (currentToken === searchToken) {
            results.value = [];
        }
    } finally {
        if (currentToken === searchToken) {
            isLoading.value = false;
        }
    }
}

function scheduleSearch(term) {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    debounceTimer = setTimeout(() => {
        runSearch(term);
    }, 160);
}

function handleFocus() {
    if (query.value.trim().length > 0) {
        dropdownOpen.value = true;
        if (results.value.length === 0) {
            runSearch(query.value.trim());
        }
    }
}

function handleInput() {
    const trimmed = query.value.trim();
    if (!trimmed) {
        dropdownOpen.value = false;
        results.value = [];
        return;
    }
    dropdownOpen.value = true;
    scheduleSearch(trimmed);
}

function chooseCustomer(entry) {
    emit('select', entry);
    query.value = '';
    results.value = [];
    dropdownOpen.value = false;
}

function openQuickCreate() {
    const initial = query.value.trim();
    dropdownOpen.value = false;
    emit('open-create', initial);
}

function handleKeydown(event) {
    if (event.key === 'ArrowDown' && results.value.length > 0) {
        event.preventDefault();
        dropdownOpen.value = true;
        highlightedIndex.value = (highlightedIndex.value + 1) % results.value.length;
        return;
    }

    if (event.key === 'ArrowUp' && results.value.length > 0) {
        event.preventDefault();
        dropdownOpen.value = true;
        highlightedIndex.value =
            (highlightedIndex.value - 1 + results.value.length) % results.value.length;
        return;
    }

    if (event.key === 'Enter') {
        if (!dropdownOpen.value) {
            return;
        }
        event.preventDefault();
        if (results.value.length > 0) {
            const idx = Math.min(highlightedIndex.value, results.value.length - 1);
            chooseCustomer(results.value[Math.max(0, idx)]);
        } else if (query.value.trim() !== '') {
            openQuickCreate();
        }
        return;
    }

    if (event.key === 'Escape' && dropdownOpen.value) {
        event.preventDefault();
        event.stopPropagation();
        dropdownOpen.value = false;
    }
}

function focusInput() {
    inputRef.value?.focus();
    if (typeof inputRef.value?.select === 'function') {
        inputRef.value.select();
    }
}

function handleClickOutside(event) {
    if (containerRef.value && !containerRef.value.contains(event.target)) {
        dropdownOpen.value = false;
    }
}

onMounted(() => {
    if (typeof document !== 'undefined') {
        document.addEventListener('mousedown', handleClickOutside);
    }
});

onBeforeUnmount(() => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    if (typeof document !== 'undefined') {
        document.removeEventListener('mousedown', handleClickOutside);
    }
});

defineExpose({
    focusInput,
});
</script>
