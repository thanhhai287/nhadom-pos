import axios from 'axios';

export function getCsrfToken() {
    if (typeof document === 'undefined') {
        return '';
    }

    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

export const posHttp = axios.create({
    withCredentials: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'Content-Type': 'application/json',
    },
});

posHttp.interceptors.request.use((config) => {
    const token = getCsrfToken();
    if (token) {
        config.headers = config.headers || {};
        config.headers['X-CSRF-TOKEN'] = token;
    }
    return config;
});

function unwrapListPayload(payload) {
    if (Array.isArray(payload)) {
        return payload;
    }
    if (payload && Array.isArray(payload.data)) {
        return payload.data;
    }
    return [];
}

export function normalizeCatalogProduct(item) {
    return {
        id: Number(item.id),
        product_name: item.product_name || '',
        product_code: item.product_code || '',
        barcode: item.barcode || item.product_code || '',
        product_barcode: item.product_barcode ?? null,
        category_id: Number(item.category_id) || 0,
        product_price_old: Number(item.price) || 0,
        product_price: Number(item.effective_price ?? item.product_price) || 0,
        quantity: typeof item.quantity === 'number' ? item.quantity : Number(item.quantity) || 0,
        unit: item.unit || '',
        image: item.image_url || item.image || '',
        product_is_discount: Number(item.product_is_discount) || 0,
        product_discount_percentage: Number(item.product_discount_percentage) || 0,
        product_discount_amount: Number(item.product_discount_amount) || 0,
    };
}

export async function fetchPosProducts(url = '/app/pos/products') {
    const response = await posHttp.get(url);
    return unwrapListPayload(response.data).map(normalizeCatalogProduct);
}

export async function fetchPosCategories(url = '/app/pos/categories') {
    const response = await posHttp.get(url);
    return unwrapListPayload(response.data);
}

export async function submitPosCheckout(payload, url = '/app/pos/checkout') {
    const response = await posHttp.post(url, payload);
    return response.data;
}

export function extractApiError(
    error,
    fallbackMessage = 'Không thể hoàn tất thanh toán. Vui lòng kiểm tra lại thông tin và thử lại.'
) {
    if (!error || !error.response || error.response.status === 0) {
        return 'Không thể kết nối máy chủ. Vui lòng kiểm tra kết nối mạng và thử lại.';
    }

    const { status, data } = error.response;

    if (status === 403) {
        return 'Bạn không có quyền thực hiện thanh toán đơn hàng này.';
    }

    if (status === 419) {
        return 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và đăng nhập lại.';
    }

    if (data && data.errors && typeof data.errors === 'object') {
        const messages = Object.values(data.errors).flat().filter(Boolean);
        if (messages.length > 0) {
            return messages.join(' ');
        }
    }

    if (data && typeof data.message === 'string' && data.message.trim() !== '') {
        return data.message;
    }

    return fallbackMessage;
}
