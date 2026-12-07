<template>
    <div
        v-if="open"
        class="pos-modal-backdrop pos-modal-backdrop--center"
        role="dialog"
        aria-modal="true"
        aria-label="Thêm khách hàng nhanh"
        @click.self="handleClose"
    >
        <div class="pos-dialog pos-quick-customer-modal">
            <header class="pos-dialog__header">
                <h2 class="pos-dialog__title">
                    <i class="bi bi-person-plus-fill" aria-hidden="true"></i>
                    <span>Thêm khách hàng mới</span>
                </h2>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-dialog__close"
                    :disabled="isSubmitting"
                    aria-label="Đóng cửa sổ thêm khách"
                    @click="handleClose"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>

            <form class="pos-dialog__body pos-quick-customer-form" @submit.prevent="handleSubmit">
                <div v-if="errorMessage" class="pos-alert pos-alert--danger" role="alert">
                    <span>{{ errorMessage }}</span>
                </div>

                <div class="pos-form-grid">
                    <div class="pos-form-field">
                        <label for="pos-new-customer-name" class="pos-form-field__label">
                            Tên khách hàng <span class="pos-required">*</span>
                        </label>
                        <input
                            id="pos-new-customer-name"
                            ref="nameInputRef"
                            v-model="form.customer_name"
                            type="text"
                            class="pos-input"
                            required
                            placeholder="VD: Nguyễn Văn An"
                        >
                    </div>

                    <div class="pos-form-field">
                        <label for="pos-new-customer-phone" class="pos-form-field__label">
                            Số điện thoại <span class="pos-required">*</span>
                        </label>
                        <input
                            id="pos-new-customer-phone"
                            v-model="form.customer_phone"
                            type="tel"
                            class="pos-input"
                            required
                            placeholder="VD: 0912345678"
                        >
                    </div>
                </div>

                <div class="pos-form-grid">
                    <div class="pos-form-field">
                        <label for="pos-new-customer-province" class="pos-form-field__label">
                            Tỉnh / Thành phố
                        </label>
                        <select
                            id="pos-new-customer-province"
                            v-model="form.province_code"
                            class="pos-input pos-select"
                            @change="handleProvinceChange"
                        >
                            <option value="">-- Chọn Tỉnh / Thành phố --</option>
                            <option
                                v-for="province in provinces"
                                :key="province.code"
                                :value="province.code"
                            >
                                {{ province.name }}
                            </option>
                        </select>
                    </div>

                    <div class="pos-form-field">
                        <label for="pos-new-customer-ward" class="pos-form-field__label">
                            Xã / Phường / Đặc khu
                        </label>
                        <select
                            id="pos-new-customer-ward"
                            v-model="form.ward_code"
                            class="pos-input pos-select"
                            :disabled="!form.province_code || isLoadingWards"
                        >
                            <option value="">
                                {{ isLoadingWards ? 'Đang tải danh sách xã/phường...' : '-- Chọn Xã / Phường --' }}
                            </option>
                            <option
                                v-for="ward in wards"
                                :key="ward.code"
                                :value="ward.code"
                            >
                                {{ ward.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="pos-form-field">
                    <label for="pos-new-customer-address" class="pos-form-field__label">
                        Số nhà, tên đường
                    </label>
                    <input
                        id="pos-new-customer-address"
                        v-model="form.address"
                        type="text"
                        class="pos-input"
                        placeholder="Không bắt buộc"
                    >
                </div>

                <div class="pos-form-field">
                    <label for="pos-new-customer-note" class="pos-form-field__label">
                        Ghi chú
                    </label>
                    <input
                        id="pos-new-customer-note"
                        v-model="form.note"
                        type="text"
                        class="pos-input"
                        placeholder="Không bắt buộc"
                    >
                </div>

                <div class="pos-dialog__footer pos-quick-customer-form__footer">
                    <button
                        type="button"
                        class="pos-btn pos-btn--secondary"
                        :disabled="isSubmitting"
                        @click="handleClose"
                    >
                        Hủy (Esc)
                    </button>
                    <button
                        type="submit"
                        class="pos-btn pos-btn--primary"
                        :disabled="isSubmitting"
                    >
                        <span v-if="isSubmitting" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                        <span>{{ isSubmitting ? 'Đang lưu...' : 'Lưu & Chọn khách' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { nextTick, reactive, ref, watch } from 'vue';
import {
    createPosCustomer,
    extractApiError,
    fetchPosProvinces,
    fetchPosWards,
} from '../api';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    initialQuery: {
        type: String,
        default: '',
    },
    customersUrl: {
        type: String,
        default: '/app/pos/customers',
    },
    provincesUrl: {
        type: String,
        default: '/app/pos/locations/provinces',
    },
});

const emit = defineEmits(['close', 'created']);

const nameInputRef = ref(null);
const provinces = ref([]);
const wards = ref([]);
const isLoadingWards = ref(false);
const isSubmitting = ref(false);
const errorMessage = ref('');

const form = reactive({
    customer_name: '',
    customer_phone: '',
    province_code: '',
    ward_code: '',
    address: '',
    note: '',
});

function resetForm(seedQuery = '') {
    const trimmed = String(seedQuery || '').trim();
    const looksLikePhone = /^[\d+\s.\-()]{6,}$/.test(trimmed);

    form.customer_name = looksLikePhone ? '' : trimmed;
    form.customer_phone = looksLikePhone ? trimmed : '';
    form.province_code = '';
    form.ward_code = '';
    form.address = '';
    form.note = '';
    wards.value = [];
    errorMessage.value = '';
}

async function ensureProvincesLoaded() {
    if (provinces.value.length > 0) {
        return;
    }

    try {
        provinces.value = await fetchPosProvinces(props.provincesUrl);
    } catch (error) {
        provinces.value = [];
    }
}

async function handleProvinceChange() {
    form.ward_code = '';
    wards.value = [];

    if (!form.province_code) {
        return;
    }

    isLoadingWards.value = true;
    try {
        wards.value = await fetchPosWards(form.province_code, props.provincesUrl);
    } catch (error) {
        wards.value = [];
    } finally {
        isLoadingWards.value = false;
    }
}

function handleClose() {
    if (isSubmitting.value) {
        return;
    }
    emit('close');
}

async function handleSubmit() {
    if (isSubmitting.value) {
        return;
    }

    isSubmitting.value = true;
    errorMessage.value = '';

    try {
        const created = await createPosCustomer(
            {
                customer_name: form.customer_name,
                customer_phone: form.customer_phone,
                province_code: form.province_code || null,
                ward_code: form.ward_code || null,
                address: form.address || null,
                note: form.note || null,
            },
            props.customersUrl
        );

        emit('created', created);
    } catch (error) {
        errorMessage.value = extractApiError(
            error,
            'Không thể tạo khách hàng. Vui lòng kiểm tra lại thông tin.'
        );
    } finally {
        isSubmitting.value = false;
    }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            resetForm(props.initialQuery);
            ensureProvincesLoaded();
            await nextTick();
            nameInputRef.value?.focus();
        }
    }
);
</script>
