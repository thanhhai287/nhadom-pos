import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CheckoutModal from '../components/CheckoutModal.vue';
import CustomerPicker from '../components/CustomerPicker.vue';

describe('T23 POS Credit Limit Checks (CustomerPicker & CheckoutModal)', () => {
    const sampleItems = [
        { id: 1, product_name: 'Hạt điều rang muối', product_price: 200000, quantity: 1 },
    ];

    it('displays customer current debt and overdue/over-limit indicator in CustomerPicker', () => {
        const wrapper = mount(CustomerPicker, {
            props: {
                customer: {
                    id: 18,
                    customer_name: 'Trần Quốc Bảo',
                    customer_phone: '0909888777',
                    debt_amount: 450000,
                    credit_limit_amount: 400000,
                    credit_limit_days: 30,
                    credit_limit_mode: 'block',
                    oldest_debt_days: 35,
                    is_overdue: true,
                },
            },
        });

        expect(wrapper.find('.pos-customer-picker__debt').exists()).toBe(true);
        expect(wrapper.text()).toContain('450.000 ₫');
        expect(wrapper.text()).toContain('Quá hạn 35 ngày');
    });

    it('blocks credit checkout in CheckoutModal when projected debt exceeds credit_limit_amount in block mode', () => {
        const wrapper = mount(CheckoutModal, {
            props: {
                open: true,
                customer: {
                    id: 20,
                    customer_name: 'Nguyễn Thị Mai',
                    customer_phone: '0911222333',
                    debt_amount: 350000,
                    credit_limit_amount: 500000,
                    credit_limit_days: null,
                    credit_limit_mode: 'block',
                    oldest_debt_days: 5,
                    is_overdue: false,
                },
                items: sampleItems,
                totalQuantity: 1,
                totalPrice: 200000,
                payments: [{ id: 1, method: 'cash', amount: 0 }], // shortfall 200,000 -> projected 550,000 > 500,000
                canSellOnCredit: true,
                sellOnCredit: true,
            },
        });

        expect(wrapper.find('.pos-credit-limit-alert.is-blocked').exists()).toBe(true);
        expect(wrapper.text()).toContain('Chặn bán ghi nợ');
        expect(wrapper.text()).toContain('550.000 ₫');
        expect(wrapper.find('.pos-credit-option__checkbox').exists()).toBe(false);
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeDefined();
    });

    it('blocks credit checkout when customer has overdue invoice exceeding credit_limit_days in block mode', () => {
        const wrapper = mount(CheckoutModal, {
            props: {
                open: true,
                customer: {
                    id: 21,
                    customer_name: 'Lê Hoàng Nam',
                    debt_amount: 100000,
                    credit_limit_amount: 2000000,
                    credit_limit_days: 15,
                    credit_limit_mode: 'block',
                    has_unpaid_invoice: true,
                    oldest_debt_days: 22,
                    is_overdue: true,
                },
                items: sampleItems,
                totalQuantity: 1,
                totalPrice: 200000,
                payments: [{ id: 1, method: 'cash', amount: 50000 }],
                canSellOnCredit: true,
                sellOnCredit: true,
            },
        });

        expect(wrapper.find('.pos-credit-limit-alert.is-blocked').exists()).toBe(true);
        expect(wrapper.text()).toContain('quá hạn 22 ngày');
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeDefined();
    });

    it('shows Vietnamese warning but allows credit checkout when credit_limit_mode is warn', () => {
        const wrapper = mount(CheckoutModal, {
            props: {
                open: true,
                customer: {
                    id: 22,
                    customer_name: 'Phạm Văn Hùng',
                    debt_amount: 400000,
                    credit_limit_amount: 500000,
                    credit_limit_days: 30,
                    credit_limit_mode: 'warn',
                    oldest_debt_days: 40,
                    is_overdue: true,
                },
                items: sampleItems,
                totalQuantity: 1,
                totalPrice: 200000,
                payments: [{ id: 1, method: 'cash', amount: 0 }], // projected 600,000 > 500,000 + overdue 40 > 30
                canSellOnCredit: true,
                sellOnCredit: true,
            },
        });

        expect(wrapper.find('.pos-credit-limit-alert.is-warn').exists()).toBe(true);
        expect(wrapper.text()).toContain('Cảnh báo hạn mức nợ');
        expect(wrapper.find('.pos-credit-option__checkbox').exists()).toBe(true);
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeUndefined();
    });
});
