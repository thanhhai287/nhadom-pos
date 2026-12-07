import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import PaymentSuccess from '../components/PaymentSuccess.vue';

describe('T14 PaymentSuccess browser printing and copy receipt', () => {
    it('allows choosing K57/K80/A4 paper size and emits print and copy-receipt events', async () => {
        const wrapper = mount(PaymentSuccess, {
            props: {
                sale: {
                    sale_id: 42,
                    reference: 'SL-00042',
                    customer_name: 'Khách lẻ',
                    total: 85000,
                    change: 15000,
                    due: 0,
                },
                defaultPaperSize: 'k80',
            },
        });

        expect(wrapper.text()).toContain('SL-00042');
        expect(wrapper.text()).toContain('In hóa đơn (K80)');

        const sizeButtons = wrapper.findAll('.pos-payment-success__print-sizes .pos-discount-toggle__btn');
        expect(sizeButtons).toHaveLength(3);

        // Switch to K57
        await sizeButtons[0].trigger('click');
        expect(wrapper.text()).toContain('In hóa đơn (K57)');

        const footerButtons = wrapper.findAll('.pos-payment-success__footer button');
        await footerButtons[0].trigger('click');
        expect(wrapper.emitted('print')?.[0]).toEqual(['k57']);

        // Copy receipt button remains intact
        await footerButtons[1].trigger('click');
        expect(wrapper.emitted('copy-receipt')).toBeTruthy();
    });
});
