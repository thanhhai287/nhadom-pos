import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CashShiftModal from '../components/CashShiftModal.vue';

describe('T15 CashShiftModal', () => {
    it('emits open-shift with opening_cash when no active shift is open', async () => {
        const wrapper = mount(CashShiftModal, {
            props: {
                open: true,
                requireShift: true,
                shift: null,
            },
        });

        expect(wrapper.text()).toContain('Mở ca bán hàng mới');
        const input = wrapper.find('#pos-shift-opening-cash');
        await input.setValue('500.000');

        await wrapper.find('.pos-modal-drawer__footer .pos-btn--primary').trigger('click');
        expect(wrapper.emitted('open-shift')?.[0]).toEqual([
            {
                opening_cash: 500000,
                note: null,
            },
        ]);
    });

    it('renders active shift summary, computes difference, and emits close-shift', async () => {
        const wrapper = mount(CashShiftModal, {
            props: {
                open: true,
                shift: {
                    id: 7,
                    user_name: 'Thu Ngân A',
                    opened_at: '07/12/2026 08:00',
                    opening_cash: 500000,
                    status: 'open',
                },
                summary: {
                    sales_count: 3,
                    opening_cash: 500000,
                    by_method: {
                        Cash: 130000,
                        'Bank Transfer': 100000,
                        Card: 0,
                        'E-Wallet': 0,
                    },
                    cash_refunds: 0,
                    expected_cash: 630000,
                },
            },
        });

        expect(wrapper.text()).toContain('Ca bán hàng #7 (Đang mở)');
        expect(wrapper.text()).toContain('630.000 ₫');

        const countedInput = wrapper.find('#pos-shift-counted-cash');
        await countedInput.setValue('625.000');
        expect(wrapper.text()).toContain('-5.000 ₫');

        await wrapper.find('.pos-modal-drawer__footer .pos-btn--danger').trigger('click');
        expect(wrapper.emitted('close-shift')?.[0]).toEqual([
            {
                counted_cash: 625000,
                note: null,
            },
        ]);
    });
});
