export const SHOP_CART_STORAGE_KEY = 'nhadom.shop.cart.v1';

export function formatShopVnd(amount) {
    const safe = Math.max(0, Math.round(Number(amount) || 0));
    return `${new Intl.NumberFormat('vi-VN').format(safe)} ₫`;
}

export function buildShopLineKey(productId, variantId = null, unitId = null) {
    return `${Number(productId) || 0}:v${Number(variantId) || 0}:u${Number(unitId) || 0}`;
}

export function loadShopCart(storage = globalThis?.localStorage) {
    if (!storage || typeof storage.getItem !== 'function') {
        return [];
    }
    try {
        const raw = storage.getItem(SHOP_CART_STORAGE_KEY);
        if (!raw) {
            return [];
        }
        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) {
            return [];
        }
        return parsed
            .filter((row) => row && Number(row.product_id) > 0 && Number(row.quantity) > 0)
            .map((row) => ({
                line_key: buildShopLineKey(row.product_id, row.variant_id, row.product_unit_id),
                product_id: Number(row.product_id),
                variant_id: row.variant_id ? Number(row.variant_id) : null,
                variant_label: row.variant_label ? String(row.variant_label) : '',
                product_unit_id: row.product_unit_id ? Number(row.product_unit_id) : null,
                unit_name: row.unit_name ? String(row.unit_name) : 'Cái',
                product_name: String(row.product_name || ''),
                unit_price: Math.max(0, Math.round(Number(row.unit_price) || 0)),
                quantity: Math.max(1, Number.parseInt(row.quantity, 10) || 1),
            }));
    } catch (err) {
        return [];
    }
}

export function saveShopCart(items, storage = globalThis?.localStorage) {
    if (!storage || typeof storage.setItem !== 'function') {
        return;
    }
    try {
        storage.setItem(SHOP_CART_STORAGE_KEY, JSON.stringify(items));
    } catch (err) {
        // Ignore quota errors
    }
}

export function clearShopCart(storage = globalThis?.localStorage) {
    if (!storage || typeof storage.removeItem !== 'function') {
        return;
    }
    try {
        storage.removeItem(SHOP_CART_STORAGE_KEY);
    } catch (err) {
        // Ignore storage errors
    }
}

export function addItemToShopCart(items, incoming) {
    const list = Array.isArray(items) ? [...items] : [];
    const productId = Number(incoming.product_id);
    if (!(productId > 0)) {
        return list;
    }

    const variantId = incoming.variant_id ? Number(incoming.variant_id) : null;
    const unitId = incoming.product_unit_id ? Number(incoming.product_unit_id) : null;
    const lineKey = buildShopLineKey(productId, variantId, unitId);
    const addQty = Math.max(1, Number.parseInt(incoming.quantity, 10) || 1);

    const existingIdx = list.findIndex((item) => item.line_key === lineKey);
    if (existingIdx >= 0) {
        const current = list[existingIdx];
        list[existingIdx] = {
            ...current,
            unit_price: Math.max(0, Math.round(Number(incoming.unit_price ?? current.unit_price) || 0)),
            quantity: current.quantity + addQty,
        };
        return list;
    }

    list.push({
        line_key: lineKey,
        product_id: productId,
        variant_id: variantId,
        variant_label: incoming.variant_label ? String(incoming.variant_label) : '',
        product_unit_id: unitId,
        unit_name: incoming.unit_name ? String(incoming.unit_name) : 'Cái',
        product_name: String(incoming.product_name || ''),
        unit_price: Math.max(0, Math.round(Number(incoming.unit_price) || 0)),
        quantity: addQty,
    });

    return list;
}

export function updateShopCartQuantity(items, lineKey, nextQuantity) {
    const list = Array.isArray(items) ? [...items] : [];
    const qty = Number.parseInt(nextQuantity, 10) || 0;
    if (qty <= 0) {
        return list.filter((item) => item.line_key !== lineKey);
    }

    return list.map((item) =>
        item.line_key === lineKey
            ? {
                  ...item,
                  quantity: qty,
              }
            : item
    );
}

export function summarizeShopCart(items) {
    const list = Array.isArray(items) ? items : [];
    let totalQuantity = 0;
    let totalPrice = 0;

    for (const item of list) {
        const qty = Math.max(0, Number.parseInt(item.quantity, 10) || 0);
        const price = Math.max(0, Math.round(Number(item.unit_price) || 0));
        totalQuantity += qty;
        totalPrice += qty * price;
    }

    return {
        totalQuantity,
        totalPrice,
        orderItemsPayload: list.map((item) => ({
            product_id: item.product_id,
            quantity: item.quantity,
            ...(item.product_unit_id ? { product_unit_id: item.product_unit_id } : {}),
            ...(item.variant_id ? { variant_id: item.variant_id } : {}),
        })),
    };
}

export function generateShopOrderUuid() {
    const cryptoApi = globalThis?.crypto;
    if (cryptoApi && typeof cryptoApi.randomUUID === 'function') {
        return cryptoApi.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const nibble = (Math.random() * 16) | 0;
        const value = char === 'x' ? nibble : (nibble & 0x3) | 0x8;
        return value.toString(16);
    });
}

export const SHOP_IDEMPOTENCY_KEY_PATTERN = /^[A-Za-z0-9_-]{8,64}$/;

/**
 * Idempotency key for one checkout attempt (server field `idempotency_key`, [A-Za-z0-9_-]{8,64}).
 * The same key is reused for double clicks and retries after a lost response / network error,
 * so the server never creates a second order; it is renewed only after a successful order.
 */
export function createShopOrderIdempotency(generate = generateShopOrderUuid) {
    let currentKey = null;

    return {
        current() {
            if (!currentKey) {
                const candidate = String(generate() || '');
                currentKey = SHOP_IDEMPOTENCY_KEY_PATTERN.test(candidate)
                    ? candidate
                    : generateShopOrderUuid();
            }
            return currentKey;
        },
        reset() {
            currentKey = null;
        },
    };
}

export function initShopStorefront(doc = globalThis?.document) {
    if (!doc) {
        return null;
    }
    const root = doc.getElementById('nd-shop-root');
    if (!root) {
        return null;
    }

    const catalogEl = doc.getElementById('nd-shop-catalog-data');
    let catalog = [];
    if (catalogEl) {
        try {
            catalog = JSON.parse(catalogEl.textContent || '[]');
        } catch (err) {
            catalog = [];
        }
    }
    const catalogById = new Map(catalog.map((p) => [Number(p.id), p]));

    let cartItems = loadShopCart();
    let isSubmittingOrder = false;
    const orderIdempotency = createShopOrderIdempotency();

    const drawer = root.querySelector('[data-shop-drawer]');
    const backdrop = root.querySelector('[data-shop-backdrop]');
    const stickyBar = root.querySelector('[data-shop-sticky-bar]');
    const cartListEl = root.querySelector('[data-shop-cart-items]');
    const emptyNoticeEl = root.querySelector('[data-shop-empty-notice]');
    const summaryBoxEl = root.querySelector('[data-shop-summary-box]');
    const itemsInputEl = root.querySelector('[data-shop-items-input]');
    const checkoutForm = root.querySelector('[data-shop-checkout-form]');
    const errorBoxEl = root.querySelector('[data-shop-form-error]');
    const submitBtnEl = root.querySelector('[data-shop-submit-btn]');
    const provinceSelect = root.querySelector('[data-shop-province-select]');
    const wardSelect = root.querySelector('[data-shop-ward-select]');

    function openCartDrawer() {
        if (drawer) {
            drawer.hidden = false;
        }
        if (backdrop) {
            backdrop.hidden = false;
        }
    }

    function closeCartDrawer() {
        if (drawer) {
            drawer.hidden = true;
        }
        if (backdrop) {
            backdrop.hidden = true;
        }
    }

    function renderCart() {
        const summary = summarizeShopCart(cartItems);

        root.querySelectorAll('[data-shop-cart-count]').forEach((el) => {
            el.textContent = String(summary.totalQuantity);
        });
        root.querySelectorAll('[data-shop-cart-total]').forEach((el) => {
            el.textContent = formatShopVnd(summary.totalPrice);
        });

        if (stickyBar) {
            stickyBar.hidden = summary.totalQuantity === 0;
        }
        if (emptyNoticeEl) {
            emptyNoticeEl.hidden = cartItems.length > 0;
        }
        if (summaryBoxEl) {
            summaryBoxEl.hidden = cartItems.length === 0;
        }
        if (itemsInputEl) {
            itemsInputEl.value = JSON.stringify(summary.orderItemsPayload);
        }
        if (submitBtnEl) {
            submitBtnEl.disabled = cartItems.length === 0 || isSubmittingOrder;
        }

        if (cartListEl) {
            cartListEl.innerHTML = '';
            for (const item of cartItems) {
                const row = doc.createElement('div');
                row.className = 'nd-shop__cart-item';
                row.innerHTML = `
                    <div class="nd-shop__cart-item-info">
                        <div class="font-weight-bold"></div>
                        <div class="small text-muted"></div>
                    </div>
                    <div class="nd-shop__cart-item-controls">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-cart-dec>-</button>
                        <span class="nd-shop__cart-item-qty">${item.quantity}</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-cart-inc>+</button>
                        <button type="button" class="btn btn-sm btn-outline-danger ml-1" data-cart-del aria-label="Xóa khỏi giỏ">×</button>
                    </div>
                `;
                const titleNode = row.querySelector('.font-weight-bold');
                const metaNode = row.querySelector('.small');
                titleNode.textContent = item.variant_label
                    ? `${item.product_name} (${item.variant_label})`
                    : item.product_name;
                metaNode.textContent = `${formatShopVnd(item.unit_price)} / ${item.unit_name} • Thành tiền: ${formatShopVnd(item.unit_price * item.quantity)}`;

                row.querySelector('[data-cart-dec]').addEventListener('click', () => {
                    cartItems = updateShopCartQuantity(cartItems, item.line_key, item.quantity - 1);
                    saveShopCart(cartItems);
                    renderCart();
                });
                row.querySelector('[data-cart-inc]').addEventListener('click', () => {
                    cartItems = updateShopCartQuantity(cartItems, item.line_key, item.quantity + 1);
                    saveShopCart(cartItems);
                    renderCart();
                });
                row.querySelector('[data-cart-del]').addEventListener('click', () => {
                    cartItems = updateShopCartQuantity(cartItems, item.line_key, 0);
                    saveShopCart(cartItems);
                    renderCart();
                });
                cartListEl.appendChild(row);
            }
        }
    }

    root.querySelectorAll('[data-shop-open-cart]').forEach((btn) => {
        btn.addEventListener('click', openCartDrawer);
    });
    root.querySelectorAll('[data-shop-close-cart]').forEach((btn) => {
        btn.addEventListener('click', closeCartDrawer);
    });
    if (backdrop) {
        backdrop.addEventListener('click', closeCartDrawer);
    }

    root.querySelectorAll('[data-shop-card]').forEach((cardEl) => {
        const pid = Number(cardEl.getAttribute('data-product-id'));
        const productMeta = catalogById.get(pid);
        const variantSel = cardEl.querySelector('[data-card-variant-select]');
        const unitSel = cardEl.querySelector('[data-card-unit-select]');
        const priceEl = cardEl.querySelector('[data-card-price]');
        const unitLabelEl = cardEl.querySelector('[data-card-unit]');

        const syncCardDisplayPrice = () => {
            if (!productMeta || !priceEl) {
                return;
            }
            let unitPrice = productMeta.effective_price;
            let unitName = productMeta.product_unit || 'Cái';
            let ratio = 1;

            if (unitSel && unitSel.value) {
                const u = (productMeta.units || []).find((x) => Number(x.id) === Number(unitSel.value));
                if (u) {
                    unitPrice = u.price;
                    unitName = u.unit_name;
                    ratio = Math.max(1, Number(u.ratio) || 1);
                }
            }
            if (variantSel && variantSel.value) {
                const v = (productMeta.variants || []).find((x) => Number(x.id) === Number(variantSel.value));
                if (v) {
                    unitPrice = v.price * ratio;
                }
            }

            priceEl.textContent = formatShopVnd(unitPrice);
            if (unitLabelEl) {
                unitLabelEl.textContent = `/ ${unitName}`;
            }
        };

        variantSel?.addEventListener('change', syncCardDisplayPrice);
        unitSel?.addEventListener('change', syncCardDisplayPrice);
        syncCardDisplayPrice();

        const addBtn = cardEl.querySelector('[data-shop-add-btn]');
        addBtn?.addEventListener('click', () => {
            if (!productMeta) {
                return;
            }
            let variantId = null;
            let variantLabel = '';
            let unitId = null;
            let unitName = productMeta.product_unit || 'Cái';
            let ratio = 1;
            let unitPrice = productMeta.effective_price;

            if (unitSel && unitSel.value) {
                const u = (productMeta.units || []).find((x) => Number(x.id) === Number(unitSel.value));
                if (u) {
                    unitId = Number(u.id);
                    unitName = u.unit_name;
                    ratio = Math.max(1, Number(u.ratio) || 1);
                    unitPrice = u.price;
                }
            }
            if (variantSel && variantSel.value) {
                const v = (productMeta.variants || []).find((x) => Number(x.id) === Number(variantSel.value));
                if (v) {
                    variantId = Number(v.id);
                    variantLabel = v.variant_label;
                    unitPrice = v.price * ratio;
                }
            }

            cartItems = addItemToShopCart(cartItems, {
                product_id: productMeta.id,
                product_name: productMeta.product_name,
                variant_id: variantId,
                variant_label: variantLabel,
                product_unit_id: unitId,
                unit_name: unitName,
                unit_price: unitPrice,
                quantity: 1,
            });
            saveShopCart(cartItems);
            renderCart();
            openCartDrawer();
        });
    });

    if (provinceSelect && wardSelect) {
        const wardsUrl = root.getAttribute('data-wards-url') || '/shop/locations/wards';
        provinceSelect.addEventListener('change', async () => {
            const code = provinceSelect.value;
            wardSelect.innerHTML = '<option value="">-- Chọn Xã/Phường --</option>';
            wardSelect.disabled = true;
            if (!code) {
                return;
            }
            try {
                const res = await fetch(`${wardsUrl}?province_code=${encodeURIComponent(code)}`, {
                    headers: { Accept: 'application/json' },
                });
                const json = await res.json();
                const wards = Array.isArray(json.wards) ? json.wards : [];
                for (const w of wards) {
                    const opt = doc.createElement('option');
                    opt.value = w.code;
                    opt.textContent = w.name;
                    wardSelect.appendChild(opt);
                }
                wardSelect.disabled = wards.length === 0;
            } catch (err) {
                wardSelect.disabled = false;
            }
        });
    }

    if (checkoutForm) {
        checkoutForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (isSubmittingOrder) {
                return;
            }
            if (errorBoxEl) {
                errorBoxEl.classList.add('d-none');
                errorBoxEl.textContent = '';
            }

            const summary = summarizeShopCart(cartItems);
            if (summary.orderItemsPayload.length === 0) {
                if (errorBoxEl) {
                    errorBoxEl.textContent = 'Giỏ hàng đang trống. Vui lòng chọn sản phẩm trước khi đặt hàng.';
                    errorBoxEl.classList.remove('d-none');
                }
                return;
            }

            const formData = new FormData(checkoutForm);
            const payload = {
                website_url: String(formData.get('website_url') || ''),
                customer_name: String(formData.get('customer_name') || ''),
                customer_phone: String(formData.get('customer_phone') || ''),
                province_code: String(formData.get('province_code') || ''),
                ward_code: String(formData.get('ward_code') || ''),
                address_detail: String(formData.get('address_detail') || ''),
                payment_method: String(formData.get('payment_method') || 'cod'),
                note: String(formData.get('note') || ''),
                items: summary.orderItemsPayload,
                idempotency_key: orderIdempotency.current(),
            };

            const csrfToken = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const orderUrl = root.getAttribute('data-order-url') || '/shop/orders';

            isSubmittingOrder = true;
            if (submitBtnEl) {
                submitBtnEl.disabled = true;
            }

            try {
                const res = await fetch(orderUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(payload),
                });

                const json = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const firstErr = json?.errors
                        ? Object.values(json.errors).flat()[0]
                        : json?.message || 'Không thể gửi đơn đặt hàng. Vui lòng kiểm tra lại thông tin.';
                    if (errorBoxEl) {
                        errorBoxEl.textContent = String(firstErr);
                        errorBoxEl.classList.remove('d-none');
                    }
                    isSubmittingOrder = false;
                    if (submitBtnEl) {
                        submitBtnEl.disabled = cartItems.length === 0;
                    }
                    return;
                }

                orderIdempotency.reset();
                clearShopCart();
                cartItems = [];
                renderCart();

                if (json?.redirect_url && typeof window !== 'undefined') {
                    window.location.assign(json.redirect_url);
                }
            } catch (err) {
                if (errorBoxEl) {
                    errorBoxEl.textContent = 'Mất kết nối mạng khi gửi đơn đặt hàng. Vui lòng thử lại.';
                    errorBoxEl.classList.remove('d-none');
                }
                isSubmittingOrder = false;
                if (submitBtnEl) {
                    submitBtnEl.disabled = cartItems.length === 0;
                }
            }
        });
    }

    renderCart();
    return {
        getCartItems: () => [...cartItems],
    };
}
