import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CheckoutModal from '../components/CheckoutModal.vue';

describe('CheckoutModal optional E-Invoice buyer section (T32)', () => {
    function mountModal(extraProps = {}) {
        return mount(CheckoutModal, {
            props: {
                open: true,
                items: [{ id: 1, product_name: 'Trà Ô Long', product_price: 50000, quantity: 2 }],
                totalQuantity: 2,
                totalPrice: 100000,
                payments: [{ id: 1, method: 'cash', amount: 100000 }],
                ...extraProps,
            },
        });
    }

    it('is collapsed by default and toggles open to emit buyer tax_code and company_name', async () => {
        const wrapper = mountModal();

        expect(wrapper.find('[data-testid="pos-einvoice-panel"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Thông tin xuất hóa đơn (MST / Tên đơn vị)');

        await wrapper.find('[data-testid="pos-einvoice-toggle"]').trigger('click');
        expect(wrapper.find('[data-testid="pos-einvoice-panel"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('Người mua không lấy hóa đơn');

        await wrapper.find('#pos-buyer-tax-code').setValue('0312345678');
        const emitted = wrapper.emitted('update:einvoiceBuyer');
        expect(emitted).toBeTruthy();
        expect(emitted[0][0].tax_code).toBe('0312345678');
    });

    it('blocks checkout confirmation when MST format is invalid and allows 10-digit or 13-digit xxxxxxxxxx-xxx', async () => {
        const wrapper = mountModal({
            einvoiceBuyer: {
                tax_code: '12345',
                company_name: 'Công ty TNHH ABC',
                company_address: '',
                email: '',
            },
        });

        expect(wrapper.find('.pos-einvoice-error').exists()).toBe(true);
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeDefined();

        await wrapper.setProps({
            einvoiceBuyer: {
                tax_code: '0312345678-001',
                company_name: 'Công ty TNHH ABC Chi Nhánh 1',
                company_address: 'Quận 1, TP.HCM',
                email: 'ketoan@abc.vn',
            },
        });

        expect(wrapper.find('.pos-einvoice-error').exists()).toBe(false);
        expect(wrapper.find('.pos-modal-drawer__submit').attributes('disabled')).toBeUndefined();
    });
});
