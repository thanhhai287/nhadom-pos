import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import * as posApi from '../api';
import CustomerPicker from '../components/CustomerPicker.vue';
import QuickCreateCustomerModal from '../components/QuickCreateCustomerModal.vue';
import { DEFAULT_WALK_IN_CUSTOMER } from '../composables/useOrderTabs';

describe('CustomerPicker & QuickCreateCustomerModal (T11)', () => {
    it('displays default Khách lẻ, shows reset button for custom customer, and opens quick-create with typed query', async () => {
        const wrapper = mount(CustomerPicker, {
            props: {
                customer: { ...DEFAULT_WALK_IN_CUSTOMER },
            },
        });

        expect(wrapper.text()).toContain('Khách lẻ');
        expect(wrapper.find('.pos-customer-picker__reset').exists()).toBe(false);

        const input = wrapper.find('#pos-customer-search-input');
        await input.setValue('0912999888');
        await wrapper.find('.pos-customer-picker__add-btn').trigger('click');

        expect(wrapper.emitted('open-create')).toBeTruthy();
        expect(wrapper.emitted('open-create')[0][0]).toBe('0912999888');

        await wrapper.setProps({
            customer: {
                id: 12,
                customer_name: 'Phạm Thu Hà',
                customer_phone: '0912999888',
            },
        });

        expect(wrapper.text()).toContain('Phạm Thu Hà');
        expect(wrapper.text()).toContain('0912999888');

        const resetBtn = wrapper.find('.pos-customer-picker__reset');
        expect(resetBtn.exists()).toBe(true);
        await resetBtn.trigger('click');
        expect(wrapper.emitted('reset')).toBeTruthy();
    });

    it('pre-fills phone from initialQuery and emits created customer on QuickCreateCustomerModal submit', async () => {
        vi.spyOn(posApi, 'fetchPosProvinces').mockResolvedValue([
            { code: '79', name: 'Thành phố Hồ Chí Minh', type: 'thành phố trung ương' },
        ]);
        const createSpy = vi.spyOn(posApi, 'createPosCustomer').mockResolvedValue({
            id: 42,
            customer_name: 'Chị Hương',
            customer_phone: '0909123456',
            phone_normalized: '0909123456',
        });

        const wrapper = mount(QuickCreateCustomerModal, {
            props: {
                open: false,
                initialQuery: '0909 123 456',
            },
        });

        await wrapper.setProps({ open: true });

        const phoneInput = wrapper.find('#pos-new-customer-phone');
        expect(phoneInput.element.value).toBe('0909 123 456');

        await wrapper.find('#pos-new-customer-name').setValue('Chị Hương');
        await wrapper.find('form').trigger('submit.prevent');

        expect(createSpy).toHaveBeenCalledTimes(1);
        expect(wrapper.emitted('created')).toBeTruthy();
        expect(wrapper.emitted('created')[0][0].id).toBe(42);

        vi.restoreAllMocks();
    });
});
