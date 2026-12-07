import { calculateDiscountAmount, calculateLineGross, calculateLineSubtotal } from './useCart';
import { buildVietQrImageUrl, hasVietQrAccount } from './useVietQr';

export const CUSTOMER_DISPLAY_CHANNEL_NAME = 'nhadom.pos.customer-display';

function toPlainClone(data) {
    return JSON.parse(JSON.stringify(data));
}

export function buildCustomerDisplaySnapshot({
    items = [],
    giftItems = [],
    itemsSubtotal = 0,
    orderDiscountAmount = 0,
    promotionDiscountAmount = 0,
    voucherDiscountAmount = 0,
    appliedPromotions = [],
    appliedVoucher = null,
    totalQuantity = 0,
    totalPrice = 0,
    customer = null,
    isCheckoutOpen = false,
    bankTransferAmount = 0,
    paymentRef = '',
    vietqrConfig = null,
    webhookConfirmed = false,
    completedSale = null,
} = {}) {
    if (completedSale) {
        return toPlainClone({
            mode: 'thank_you',
            customer_name: completedSale.customer_name || customer?.customer_name || 'Khách lẻ',
            thank_you: {
                reference: completedSale.reference || '',
                total: Math.max(0, Math.round(Number(completedSale.total) || 0)),
                paid: Math.max(0, Math.round(Number(completedSale.paid) || 0)),
                change: Math.max(0, Math.round(Number(completedSale.change) || 0)),
                due: Math.max(0, Math.round(Number(completedSale.due) || 0)),
                points_earned: Math.max(0, Math.round(Number(completedSale.points_earned) || 0)),
                is_offline: Boolean(completedSale.is_offline),
            },
            items: [],
            gift_items: [],
            total_quantity: Math.max(0, Number(completedSale.quantity) || 0),
            items_subtotal: Math.max(0, Math.round(Number(completedSale.total) || 0)),
            total_discount: 0,
            order_discount_amount: 0,
            promotion_discount_amount: 0,
            voucher_discount_amount: 0,
            voucher_code: null,
            promotion_names: [],
            total_price: Math.max(0, Math.round(Number(completedSale.total) || 0)),
            vietqr: null,
        });
    }

    const safeItems = Array.isArray(items) ? items : [];
    const safeGifts = Array.isArray(giftItems) ? giftItems : [];

    const mappedItems = safeItems.map((item, idx) => {
        const gross = calculateLineGross(item);
        const lineDiscount = calculateDiscountAmount(gross, item?.discount);
        const lineSubtotal = calculateLineSubtotal(item);
        return {
            key: item.line_key || `${item.id || idx}`,
            product_name: String(item.product_name || ''),
            variant_label: item.variant_label ? String(item.variant_label) : '',
            unit_name: item.unit_name ? String(item.unit_name) : String(item.unit || ''),
            quantity: Math.max(1, Number.parseInt(item.quantity, 10) || 1),
            unit_price: Math.max(0, Math.round(Number(item.product_price) || 0)),
            line_discount: lineDiscount,
            line_subtotal: lineSubtotal,
        };
    });

    const mappedGifts = safeGifts.map((gift, idx) => ({
        key: `gift-${gift.promotion_id || 0}-${gift.product_id || idx}`,
        product_name: String(gift.product_name || 'Quà tặng khuyến mãi'),
        variant_label: gift.variant_label ? String(gift.variant_label) : '',
        quantity: Math.max(1, Number.parseInt(gift.quantity, 10) || 1),
        promotion_name: String(gift.promotion_name || ''),
    }));

    const orderDisc = Math.max(0, Math.round(Number(orderDiscountAmount) || 0));
    const promoDisc = Math.max(0, Math.round(Number(promotionDiscountAmount) || 0));
    const voucherDisc = Math.max(0, Math.round(Number(voucherDiscountAmount) || 0));
    const totalDisc = orderDisc + promoDisc + voucherDisc;

    const safeBankAmount = Math.max(0, Math.round(Number(bankTransferAmount) || 0));
    const showVietQr = Boolean(
        isCheckoutOpen && safeBankAmount > 0 && hasVietQrAccount(vietqrConfig)
    );

    const vietqrPayload = showVietQr
        ? {
              active: true,
              amount: safeBankAmount,
              payment_ref: String(paymentRef || ''),
              bank_name: String(vietqrConfig.bank_short_name || vietqrConfig.bank_bin || ''),
              bank_account_no: String(vietqrConfig.bank_account_no || ''),
              bank_account_name: String(vietqrConfig.bank_account_name || ''),
              qr_image_url: buildVietQrImageUrl(safeBankAmount, paymentRef, vietqrConfig),
              webhook_confirmed: Boolean(webhookConfirmed),
          }
        : null;

    const hasCartContent = mappedItems.length > 0;

    return toPlainClone({
        mode: !hasCartContent ? 'idle' : showVietQr ? 'vietqr' : 'cart',
        customer_name:
            customer && Number(customer.id) > 1 && customer.customer_name
                ? String(customer.customer_name)
                : 'Quý khách',
        customer_points:
            customer && Number(customer.id) > 1
                ? Math.max(0, Math.floor(Number(customer.points) || 0))
                : 0,
        thank_you: null,
        items: mappedItems,
        gift_items: mappedGifts,
        total_quantity: Math.max(0, Number(totalQuantity) || 0),
        items_subtotal: Math.max(0, Math.round(Number(itemsSubtotal) || 0)),
        total_discount: totalDisc,
        order_discount_amount: orderDisc,
        promotion_discount_amount: promoDisc,
        voucher_discount_amount: voucherDisc,
        voucher_code: appliedVoucher?.code ? String(appliedVoucher.code) : null,
        promotion_names: Array.isArray(appliedPromotions)
            ? appliedPromotions.map((p) => String(p.name || '')).filter(Boolean)
            : [],
        total_price: Math.max(0, Math.round(Number(totalPrice) || 0)),
        vietqr: vietqrPayload,
    });
}

function openBroadcastChannel(channelName = CUSTOMER_DISPLAY_CHANNEL_NAME, ChannelCtor = null) {
    const ResolvedCtor =
        ChannelCtor ||
        (typeof globalThis !== 'undefined' ? globalThis.BroadcastChannel : undefined);

    if (typeof ResolvedCtor !== 'function') {
        return null;
    }

    try {
        return new ResolvedCtor(channelName);
    } catch (err) {
        return null;
    }
}

export function createPosCustomerDisplayBroadcaster({
    getSnapshot,
    channelName = CUSTOMER_DISPLAY_CHANNEL_NAME,
    ChannelCtor = null,
} = {}) {
    const channel = openBroadcastChannel(channelName, ChannelCtor);

    function broadcastSnapshot(explicitSnapshot = null) {
        if (!channel) {
            return false;
        }
        const state = explicitSnapshot || (typeof getSnapshot === 'function' ? getSnapshot() : null);
        if (!state) {
            return false;
        }
        try {
            channel.postMessage({
                type: 'pos_state',
                state: toPlainClone(state),
                sent_at: Date.now(),
            });
            return true;
        } catch (err) {
            return false;
        }
    }

    const handleMessage = (event) => {
        const msg = event?.data;
        if (msg && msg.type === 'request_sync') {
            broadcastSnapshot();
        }
    };

    if (channel) {
        if (typeof channel.addEventListener === 'function') {
            channel.addEventListener('message', handleMessage);
        } else {
            channel.onmessage = handleMessage;
        }
    }

    function close() {
        if (!channel) {
            return;
        }
        try {
            if (typeof channel.removeEventListener === 'function') {
                channel.removeEventListener('message', handleMessage);
            } else {
                channel.onmessage = null;
            }
            channel.close();
        } catch (err) {
            // Ignore close errors
        }
    }

    return {
        isSupported: Boolean(channel),
        broadcastSnapshot,
        close,
    };
}

export function createCustomerDisplaySubscriber({
    onState,
    channelName = CUSTOMER_DISPLAY_CHANNEL_NAME,
    ChannelCtor = null,
} = {}) {
    const channel = openBroadcastChannel(channelName, ChannelCtor);

    const handleMessage = (event) => {
        const msg = event?.data;
        if (msg && msg.type === 'pos_state' && msg.state && typeof onState === 'function') {
            onState(msg.state);
        }
    };

    if (channel) {
        if (typeof channel.addEventListener === 'function') {
            channel.addEventListener('message', handleMessage);
        } else {
            channel.onmessage = handleMessage;
        }
    }

    function requestSync() {
        if (!channel) {
            return false;
        }
        try {
            channel.postMessage({
                type: 'request_sync',
                sent_at: Date.now(),
            });
            return true;
        } catch (err) {
            return false;
        }
    }

    function close() {
        if (!channel) {
            return;
        }
        try {
            if (typeof channel.removeEventListener === 'function') {
                channel.removeEventListener('message', handleMessage);
            } else {
                channel.onmessage = null;
            }
            channel.close();
        } catch (err) {
            // Ignore close errors
        }
    }

    return {
        isSupported: Boolean(channel),
        requestSync,
        close,
    };
}
