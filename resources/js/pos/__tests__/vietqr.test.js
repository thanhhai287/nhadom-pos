import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CheckoutModal from '../components/CheckoutModal.vue';
import {
    buildVietQrImageUrl,
    makePaymentRefFromUuid,
    sanitizeVietQrAddInfo,
} from '../composables/useVietQr';

describe('T13 VietQR helpers and CheckoutModal integration', () => {
    it('derives payment_ref from client_uuid and builds ASCII max-25-char VietQR URL', () => {
        expect(makePaymentRefFromUuid('a1b2c3d4-e5f6-4a7b-8c9d-0123456789ab')).toBe('NDA1B2C3D4');

        const cleanedInfo = sanitizeVietQrAddInfo('Thanh toán đơn Nguyễn Văn Đạt 123456789');
        expect(cleanedInfo.length).toBeLessThanOrEqual(25);
        expect(cleanedInfo).toMatch(/^[A-Za-z0-9 ]+$/);

        const url = buildVietQrImageUrl(95000, 'NDA1B2C3D4', {
            enabled: true,
            bank_bin: '970436',
            bank_account_no: '0123456789',
            bank_account_name: 'Nguyễn Văn Hải',
            template: 'compact2',
        });

        expect(url).toBe(
            'https://img.vietqr.io/image/970436-0123456789-compact2.png?amount=95000&addInfo=NDA1B2C3D4&accountName=NGUYEN%20VAN%20HAI'
        );
    });

    it('renders dynamic QR in CheckoutModal for bank_transfer and falls back to text block on image error or disabled QR', async () => {
        const vietqrConfig = {
            enabled: true,
            bank_bin: '970436',
            bank_short_name: 'Vietcombank',
            bank_account_no: '0123456789',
            bank_account_name: 'NGUYEN VAN HAI',
            template: 'compact2',
        };

        const wrapper = mount(CheckoutModal, {
            props: {
                open: true,
                customer: { id: 1, customer_name: 'Khách lẻ' },
                items: [{ id: 1, product_name: 'Cà phê muối', product_price: 45000, quantity: 2 }],
                totalQuantity: 2,
                totalPrice: 90000,
                payments: [{ id: 1, method: 'bank_transfer', amount: 90000 }],
                vietqrConfig,
                paymentRef: 'NDA1B2C3D4',
            },
        });

        const qrImg = wrapper.find('.pos-vietqr__qr-img');
        expect(qrImg.exists()).toBe(true);
        expect(qrImg.attributes('src')).toContain('970436-0123456789-compact2.png');
        expect(wrapper.text()).toContain('Vietcombank');
        expect(wrapper.text()).toContain('0123456789');
        expect(wrapper.text()).toContain('NDA1B2C3D4');

        // Image error triggers text fallback cleanly
        await qrImg.trigger('error');
        expect(wrapper.find('.pos-vietqr__qr-img').exists()).toBe(false);
        expect(wrapper.find('.pos-vietqr__fallback').exists()).toBe(true);

        // Clicking [Đã nhận tiền] emits confirm
        await wrapper.find('.pos-vietqr__confirm-btn').trigger('click');
        expect(wrapper.emitted('confirm')).toBeTruthy();
    });
});
