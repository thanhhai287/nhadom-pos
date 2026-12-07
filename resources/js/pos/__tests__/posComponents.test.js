import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { extractApiError, getCsrfToken } from '../api';
import CartPanel from '../components/CartPanel.vue';
import CheckoutModal from '../components/CheckoutModal.vue';

describe('POS components & api helpers', () => {
    it('reads CSRF token from meta[name="csrf-token"]', () => {
        document.head.innerHTML = '<meta name="csrf-token" content="csrf-test-token-123">';
        expect(getCsrfToken()).toBe('csrf-test-token-123');
    });

    it('formats Vietnamese API error messages for network, 403, 419, and 422 responses', () => {
        expect(extractApiError({})).toContain('Không thể kết nối máy chủ');
        expect(extractApiError({ response: { status: 403, data: {} } })).toContain('không có quyền');
        expect(extractApiError({ response: { status: 419, data: {} } })).toContain('hết hạn');
        expect(
            extractApiError({
                response: {
                    status: 422,
                    data: { errors: { items: ['Sản phẩm không đủ tồn kho.'] } },
                },
            })
        ).toBe('Sản phẩm không đủ tồn kho.');
    });

    it('renders CartPanel lines and emits checkout event', async () => {
        const wrapper = mount(CartPanel, {
            props: {
                items: [
                    {
                        id: 1,
                        product_name: 'Cà phê đen đá',
                        product_price: 20000,
                        quantity: 2,
                        isShowNote: false,
                        note: '',
                    },
                ],
                selectedItemId: 1,
                totalQuantity: 2,
                totalPrice: 40000,
            },
        });

        expect(wrapper.text()).toContain('Cà phê đen đá');
        expect(wrapper.text()).toContain('40.000 ₫');

        await wrapper.find('.pos-cart-panel__checkout-btn').trigger('click');
        expect(wrapper.emitted('open-checkout')).toBeTruthy();
    });

    it('disables CheckoutModal confirm button when paid < totalPrice and enables when enough', async () => {
        const wrapper = mount(CheckoutModal, {
            props: {
                open: true,
                items: [{ id: 1, product_name: 'Trà sen', product_price: 35000, quantity: 1 }],
                totalQuantity: 1,
                totalPrice: 35000,
                paid: 20000,
                formattedPaid: '20.000',
                paymentMethod: 'Cash',
                quickCashSuggestions: [{ label: 'Đủ tiền', amount: 35000, isExact: true }],
            },
        });

        const submitBtn = wrapper.find('.pos-modal-drawer__submit');
        expect(submitBtn.attributes('disabled')).toBeDefined();

        await wrapper.setProps({ paid: 35000, formattedPaid: '35.000' });
        expect(submitBtn.attributes('disabled')).toBeUndefined();

        await submitBtn.trigger('click');
        expect(wrapper.emitted('confirm')).toBeTruthy();
    });
});
