import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import CustomerDisplayApp from '../CustomerDisplayApp.vue';
import {
    CUSTOMER_DISPLAY_CHANNEL_NAME,
    buildCustomerDisplaySnapshot,
    createPosCustomerDisplayBroadcaster,
} from '../composables/useCustomerDisplayChannel';

// Deterministic synchronous in-memory BroadcastChannel hub for two-way testing in jsdom
class MockBroadcastChannel {
    static registry = new Map();

    constructor(name) {
        this.name = name;
        this.closed = false;
        this.listeners = new Set();
        this.onmessage = null;

        if (!MockBroadcastChannel.registry.has(name)) {
            MockBroadcastChannel.registry.set(name, new Set());
        }
        MockBroadcastChannel.registry.get(name).add(this);
    }

    addEventListener(type, listener) {
        if (type === 'message' && typeof listener === 'function') {
            this.listeners.add(listener);
        }
    }

    removeEventListener(type, listener) {
        if (type === 'message') {
            this.listeners.delete(listener);
        }
    }

    postMessage(payload) {
        if (this.closed) {
            return;
        }
        const peers = MockBroadcastChannel.registry.get(this.name) || new Set();
        const cloned = JSON.parse(JSON.stringify(payload));

        for (const peer of peers) {
            if (peer !== this && !peer.closed) {
                const event = { data: cloned };
                for (const fn of peer.listeners) {
                    fn(event);
                }
                if (typeof peer.onmessage === 'function') {
                    peer.onmessage(event);
                }
            }
        }
    }

    close() {
        this.closed = true;
        this.listeners.clear();
        MockBroadcastChannel.registry.get(this.name)?.delete(this);
    }

    static reset() {
        MockBroadcastChannel.registry.clear();
    }
}

describe('T36 CustomerDisplayApp two-way BroadcastChannel synchronization', () => {
    afterEach(() => {
        MockBroadcastChannel.reset();
    });

    it('requests initial sync on mount and updates cart items, discounts, dynamic VietQR, and thank-you screen in real time', async () => {
        const vietqrConfig = {
            enabled: true,
            bank_bin: '970436',
            bank_short_name: 'Vietcombank',
            bank_account_no: '0123456789',
            bank_account_name: 'CUA HANG NHA DOM',
            template: 'compact2',
        };

        let posState = {
            items: [
                {
                    id: 1,
                    line_key: '1:u0:v0',
                    product_name: 'Cà phê đặc sản Cầu Đất',
                    variant_label: 'Rang vừa 500g',
                    unit_name: 'Gói',
                    product_price: 90000,
                    quantity: 2,
                    discount: { type: 'amount', value: 10000 },
                },
            ],
            giftItems: [
                {
                    promotion_id: 3,
                    product_id: 99,
                    product_name: 'Phin nhôm cao cấp',
                    quantity: 1,
                    promotion_name: 'Mua 2 tặng phin',
                },
            ],
            itemsSubtotal: 170000,
            orderDiscountAmount: 5000,
            promotionDiscountAmount: 0,
            voucherDiscountAmount: 10000,
            appliedPromotions: [{ id: 3, name: 'Mua 2 tặng phin' }],
            appliedVoucher: { code: 'CHAOBAN10K' },
            totalQuantity: 2,
            totalPrice: 155000,
            customer: { id: 8, customer_name: 'Chị Lan Anh', points: 120 },
            isCheckoutOpen: false,
            bankTransferAmount: 0,
            paymentRef: 'ND99887766',
            vietqrConfig,
            webhookConfirmed: false,
            completedSale: null,
        };

        // 1. POS already running with active cart before Customer Display window opens
        const posBroadcaster = createPosCustomerDisplayBroadcaster({
            channelName: CUSTOMER_DISPLAY_CHANNEL_NAME,
            ChannelCtor: MockBroadcastChannel,
            getSnapshot: () => buildCustomerDisplaySnapshot(posState),
        });

        // 2. Customer Display mounts -> sends 'request_sync' -> immediately receives current POS cart snapshot!
        const wrapper = mount(CustomerDisplayApp, {
            props: {
                storeName: 'Tạp hóa Nhà Đòm',
                vietqrConfig,
                channelName: CUSTOMER_DISPLAY_CHANNEL_NAME,
                channelConstructor: MockBroadcastChannel,
            },
        });
        await nextTick();

        expect(wrapper.get('[data-testid="customer-display-connection"]').text()).toContain(
            'Đang đồng bộ trực tiếp'
        );
        expect(wrapper.text()).toContain('Tạp hóa Nhà Đòm');
        expect(wrapper.text()).toContain('Chị Lan Anh');
        expect(wrapper.text()).toContain('120 điểm tích lũy');
        expect(wrapper.get('[data-testid="customer-display-item"]').text()).toContain(
            'Cà phê đặc sản Cầu Đất'
        );
        expect(wrapper.get('[data-testid="customer-display-item"]').text()).toContain('x2');
        expect(wrapper.get('[data-testid="customer-display-gift"]').text()).toContain(
            'Phin nhôm cao cấp'
        );
        expect(wrapper.text()).toContain('CHAOBAN10K');
        expect(wrapper.get('[data-testid="customer-display-total"]').text()).toContain('155.000 ₫');
        expect(wrapper.find('[data-testid="customer-display-vietqr"]').exists()).toBe(false);

        // 3. Cashier opens CheckoutModal and selects Bank Transfer -> dynamic VietQR appears on Customer Display
        posState = {
            ...posState,
            isCheckoutOpen: true,
            bankTransferAmount: 155000,
        };
        posBroadcaster.broadcastSnapshot(buildCustomerDisplaySnapshot(posState));
        await nextTick();

        const qrSection = wrapper.get('[data-testid="customer-display-vietqr"]');
        expect(qrSection.text()).toContain('Vietcombank');
        expect(qrSection.text()).toContain('0123456789');
        expect(qrSection.text()).toContain('ND99887766');
        expect(qrSection.text()).toContain('155.000 ₫');
        const qrImg = wrapper.get('[data-testid="customer-display-qr-img"]');
        expect(qrImg.attributes('src')).toContain('https://img.vietqr.io/image/970436-0123456789-compact2.png');
        expect(qrImg.attributes('src')).toContain('amount=155000');

        // 4. Cashier completes sale -> warm Thank You screen is displayed
        posState = {
            ...posState,
            isCheckoutOpen: false,
            completedSale: {
                reference: 'SL-00250',
                customer_name: 'Chị Lan Anh',
                total: 155000,
                paid: 200000,
                change: 45000,
                due: 0,
                points_earned: 15,
                quantity: 2,
            },
        };
        posBroadcaster.broadcastSnapshot(buildCustomerDisplaySnapshot(posState));
        await nextTick();

        const thankYou = wrapper.get('[data-testid="customer-display-thank-you"]');
        expect(thankYou.text()).toContain('Xin chân thành cảm ơn Quý khách!');
        expect(thankYou.text()).toContain('155.000 ₫');
        expect(thankYou.text()).toContain('45.000 ₫');
        expect(thankYou.text()).toContain('+15 điểm');
        expect(thankYou.text()).toContain('SL-00250');

        // 5. Cashier starts new empty order -> returns to clean dark Welcome screen
        posState = {
            ...posState,
            items: [],
            giftItems: [],
            totalQuantity: 0,
            totalPrice: 0,
            completedSale: null,
        };
        posBroadcaster.broadcastSnapshot(buildCustomerDisplaySnapshot(posState));
        await nextTick();

        expect(wrapper.get('[data-testid="customer-display-welcome"]').text()).toContain(
            'Kính chào Quý khách!'
        );

        wrapper.unmount();
        posBroadcaster.close();
    });
});
