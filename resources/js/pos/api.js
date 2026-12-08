import axios from 'axios';

export function getCsrfToken() {
    if (typeof document === 'undefined') {
        return '';
    }

    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

export function setCsrfToken(token) {
    if (typeof document === 'undefined' || typeof token !== 'string') {
        return '';
    }

    const trimmed = token.trim();
    if (!trimmed) {
        return '';
    }

    let meta = document.querySelector('meta[name="csrf-token"]');
    if (!meta && document.head) {
        meta = document.createElement('meta');
        meta.setAttribute('name', 'csrf-token');
        document.head.appendChild(meta);
    }

    if (meta) {
        meta.setAttribute('content', trimmed);
    }

    return trimmed;
}

// Requests that hang (captive portal, half-open TCP, overloaded server) must fail
// fast so the POS can switch to offline mode instead of spinning forever.
export const POS_HTTP_TIMEOUT_MS = 15000;
export const POS_CHECKOUT_TIMEOUT_MS = 30000;
export const POS_PROBE_TIMEOUT_MS = 5000;

export const posHttp = axios.create({
    withCredentials: true,
    timeout: POS_HTTP_TIMEOUT_MS,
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

export function normalizeCatalogUnit(rawUnit) {
    if (!rawUnit || typeof rawUnit !== 'object') {
        return null;
    }

    const ratio = Math.max(1, Number.parseInt(rawUnit.ratio, 10) || 1);
    const basePrice = Number(rawUnit.price) || 0;
    const effectivePrice = Number(rawUnit.effective_price ?? rawUnit.price) || 0;

    return {
        id: Number(rawUnit.id),
        unit_name: String(rawUnit.unit_name || ''),
        ratio,
        price: basePrice,
        effective_price: effectivePrice,
        barcode: rawUnit.barcode ? String(rawUnit.barcode).trim() : null,
        is_base: Boolean(rawUnit.is_base ?? ratio === 1),
        is_default_sale: Boolean(rawUnit.is_default_sale),
        is_default_purchase: Boolean(rawUnit.is_default_purchase),
    };
}

export function normalizeCatalogVariant(rawVariant) {
    if (!rawVariant || typeof rawVariant !== 'object') {
        return null;
    }

    const basePrice = Number(rawVariant.price) || 0;
    const effectivePrice = Number(rawVariant.effective_price ?? rawVariant.price) || 0;

    return {
        id: Number(rawVariant.id),
        sku: String(rawVariant.sku || ''),
        barcode: rawVariant.barcode ? String(rawVariant.barcode).trim() : null,
        variant_label: String(rawVariant.variant_label || ''),
        attributes:
            rawVariant.attributes && typeof rawVariant.attributes === 'object'
                ? rawVariant.attributes
                : {},
        price: basePrice,
        effective_price: effectivePrice,
        quantity: typeof rawVariant.quantity === 'number' ? rawVariant.quantity : Number(rawVariant.quantity) || 0,
    };
}

export function normalizeCatalogProduct(item) {
    const normalizedUnits = Array.isArray(item.units)
        ? item.units.map(normalizeCatalogUnit).filter(Boolean)
        : [];
    const normalizedVariants = Array.isArray(item.variants)
        ? item.variants.map(normalizeCatalogVariant).filter(Boolean)
        : [];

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
        formatted_stock: item.formatted_stock || '',
        unit: item.unit || '',
        units: normalizedUnits,
        has_variants: Boolean(item.has_variants ?? normalizedVariants.length > 0),
        variants: normalizedVariants,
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

export async function fetchPosPriceLists(url = '/app/pos/price-lists') {
    const response = await posHttp.get(url);
    return unwrapListPayload(response.data);
}

export async function fetchPosPromotions(url = '/app/pos/promotions') {
    const response = await posHttp.get(url);
    return unwrapListPayload(response.data);
}

export async function validatePosVoucher(payload, url = '/app/pos/vouchers/validate') {
    const response = await posHttp.post(url, payload);
    return response.data && response.data.data ? response.data.data : response.data;
}

export async function submitPosCheckout(payload, url = '/app/pos/checkout') {
    const response = await posHttp.post(url, payload, { timeout: POS_CHECKOUT_TIMEOUT_MS });
    return response.data;
}

/**
 * Lightweight connectivity probe used to leave offline mode.
 * Resolves `true` when the server answered (any HTTP status below 500, including
 * 401/419 for an expired session), `false` on network error / timeout / 5xx.
 * A fresh CSRF token returned by the probe endpoint is written to the meta tag.
 */
export async function probePosServer(url = '/app/pos/csrf-token') {
    try {
        const response = await posHttp.get(url, {
            timeout: POS_PROBE_TIMEOUT_MS,
            headers: {
                'Cache-Control': 'no-cache',
                Pragma: 'no-cache',
            },
        });
        if (response && response.data && typeof response.data.csrf_token === 'string') {
            setCsrfToken(response.data.csrf_token);
        }
        return true;
    } catch (error) {
        const status = error && error.response ? Number(error.response.status) || 0 : 0;
        return status > 0 && status < 500;
    }
}

export function isNetworkError(error) {
    return !error || !error.response || Number(error.response.status) === 0;
}

export async function fetchPosCsrfToken(url = '/app/pos/csrf-token') {
    const response = await posHttp.get(url, {
        headers: {
            'Cache-Control': 'no-cache',
            Pragma: 'no-cache',
        },
    });
    return response.data && typeof response.data.csrf_token === 'string'
        ? response.data.csrf_token
        : '';
}

export async function searchPosCustomers(query = '', url = '/app/pos/customers') {
    const response = await posHttp.get(url, {
        params: { q: query },
    });
    return unwrapListPayload(response.data);
}

export async function createPosCustomer(payload, url = '/app/pos/customers') {
    const response = await posHttp.post(url, payload);
    return response.data && response.data.data ? response.data.data : response.data;
}

export async function fetchPosProvinces(url = '/app/pos/locations/provinces') {
    const response = await posHttp.get(url);
    return unwrapListPayload(response.data);
}

export async function fetchPosWards(provinceCode, baseUrl = '/app/pos/locations/provinces') {
    if (!provinceCode) {
        return [];
    }
    const response = await posHttp.get(`${baseUrl}/${encodeURIComponent(provinceCode)}/wards`);
    return unwrapListPayload(response.data);
}

export async function fetchPosPaymentStatus(paymentRef, amountVnd = null, baseUrl = '/app/pos/payment-status') {
    const params = {};
    if (amountVnd !== null && amountVnd !== undefined) {
        params.amount = Math.max(0, Math.round(Number(amountVnd) || 0));
    }
    const response = await posHttp.get(`${baseUrl}/${encodeURIComponent(paymentRef)}`, { params });
    return response.data;
}

export async function fetchCurrentCashShift(url = '/app/pos/shift/current') {
    const response = await posHttp.get(url);
    return response.data;
}

export async function openPosCashShift(payload, url = '/app/pos/shift/open') {
    const response = await posHttp.post(url, payload);
    return response.data;
}

export async function closePosCashShift(shiftId, payload, closeUrl = null) {
    const targetUrl = closeUrl || `/app/pos/shift/${encodeURIComponent(shiftId)}/close`;
    const response = await posHttp.post(targetUrl, payload);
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
