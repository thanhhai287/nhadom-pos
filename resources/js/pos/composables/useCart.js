import { computed, ref, watch } from 'vue';

export const CART_STORAGE_KEY = 'nhadom.pos.cart.v1';
export const LEGACY_CART_STORAGE_KEY = 'shopItems';

export function generateClientUuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const randomNibble = (Math.random() * 16) | 0;
        const value = char === 'x' ? randomNibble : (randomNibble & 0x3) | 0x8;
        return value.toString(16);
    });
}

export function buildCartLineKey(productId, unitId = null, variantId = null) {
    const pid = Number(productId) || 0;
    const uid = unitId ? Number(unitId) : 0;
    const vid = variantId ? Number(variantId) : 0;
    return `${pid}:u${uid}:v${vid}`;
}

export function resolveDefaultSaleUnit(product) {
    if (!product || !Array.isArray(product.units) || product.units.length === 0) {
        return null;
    }

    return (
        product.units.find((u) => Boolean(u.is_default_sale)) ||
        product.units.find((u) => Number(u.ratio) === 1) ||
        product.units[0] ||
        null
    );
}

export function sanitizeDiscount(raw) {
    if (!raw || typeof raw !== 'object') {
        return { type: 'amount', value: 0 };
    }

    const type = raw.type === 'percent' ? 'percent' : 'amount';
    const parsed = Number(raw.value);
    const positiveValue = Number.isFinite(parsed) && parsed > 0 ? parsed : 0;

    return {
        type,
        value: type === 'percent' ? Math.round(positiveValue * 100) / 100 : Math.round(positiveValue),
    };
}

export function calculateLineGross(item) {
    if (!item) {
        return 0;
    }
    return Math.round(Number(item.product_price) || 0) * Math.max(1, Number.parseInt(item.quantity, 10) || 1);
}

export function calculateDiscountAmount(grossAmount, discount) {
    const gross = Math.max(0, Math.round(Number(grossAmount) || 0));
    if (!discount || gross <= 0) {
        return 0;
    }

    const rawVal = Number(discount.value) || 0;
    if (rawVal <= 0) {
        return 0;
    }

    if (discount.type === 'percent') {
        return Math.round((gross * rawVal) / 100);
    }

    return Math.round(rawVal);
}

export function isDiscountInvalid(grossAmount, discount) {
    if (!discount) {
        return false;
    }
    const val = Number(discount.value) || 0;
    if (val < 0) {
        return true;
    }
    if (discount.type === 'percent') {
        return val > 100;
    }
    const gross = Math.max(0, Math.round(Number(grossAmount) || 0));
    return Math.round(val) > gross;
}

export function calculateLineSubtotal(item) {
    const gross = calculateLineGross(item);
    const discountVnd = calculateDiscountAmount(gross, item?.discount);
    return Math.max(0, gross - discountVnd);
}

export function sanitizeCartItem(raw) {
    if (!raw || raw.id === undefined || raw.id === null) {
        return null;
    }

    const productId = Number(raw.id);
    const productUnitId = raw.product_unit_id ? Number(raw.product_unit_id) : null;
    const variantId = raw.variant_id ? Number(raw.variant_id) : null;
    const unitName = raw.unit_name ? String(raw.unit_name) : raw.unit ? String(raw.unit) : '';
    const unitRatio = Math.max(1, Number.parseInt(raw.unit_ratio, 10) || 1);
    const units = Array.isArray(raw.units) ? raw.units : [];
    const discount = sanitizeDiscount(raw.discount);

    return {
        id: productId,
        line_key: buildCartLineKey(productId, productUnitId, variantId),
        quantity: Math.max(1, Number.parseInt(raw.quantity, 10) || 1),
        product_price: Number(raw.product_price) || 0,
        product_name: String(raw.product_name || ''),
        product_code: raw.product_code ? String(raw.product_code) : '',
        unit: unitName,
        product_unit_id: productUnitId,
        unit_name: unitName,
        unit_ratio: unitRatio,
        units,
        variant_id: variantId,
        variant_label: raw.variant_label ? String(raw.variant_label) : null,
        variant_price: raw.variant_price !== undefined && raw.variant_price !== null ? Number(raw.variant_price) : null,
        isShowNote: Boolean(raw.isShowNote),
        note: typeof raw.note === 'string' ? raw.note : '',
        isShowDiscount: Boolean(raw.isShowDiscount),
        discount,
        product_is_discount: Number(raw.product_is_discount) || 0,
        product_discount_percentage: Number(raw.product_discount_percentage) || 0,
        product_discount_amount: Number(raw.product_discount_amount) || 0,
    };
}

export function findCartItemIndex(list, itemOrKeyOrId) {
    if (!Array.isArray(list) || itemOrKeyOrId === null || itemOrKeyOrId === undefined) {
        return -1;
    }

    if (typeof itemOrKeyOrId === 'object') {
        if (itemOrKeyOrId.line_key) {
            const byKey = list.findIndex((entry) => entry.line_key === itemOrKeyOrId.line_key);
            if (byKey !== -1) {
                return byKey;
            }
        }
        const computedKey = buildCartLineKey(
            itemOrKeyOrId.id,
            itemOrKeyOrId.product_unit_id,
            itemOrKeyOrId.variant_id
        );
        const byComputed = list.findIndex((entry) => entry.line_key === computedKey);
        if (byComputed !== -1) {
            return byComputed;
        }
        const targetId = Number(itemOrKeyOrId.id);
        return list.findIndex((entry) => entry.id === targetId);
    }

    if (typeof itemOrKeyOrId === 'string' && itemOrKeyOrId.includes(':')) {
        return list.findIndex((entry) => entry.line_key === itemOrKeyOrId);
    }

    const numericId = Number(itemOrKeyOrId);
    return list.findIndex((entry) => entry.id === numericId);
}

function resolveStorage(customStorage) {
    if (customStorage) {
        return customStorage;
    }
    if (typeof window !== 'undefined' && window.localStorage) {
        return window.localStorage;
    }
    return null;
}

export function useCart(options = {}) {
    const storage = resolveStorage(options.storage);
    const items = ref([]);
    const selectedItemId = ref(null);
    const pendingClientUuid = ref(null);

    const totalPrice = computed(() =>
        items.value.reduce((total, item) => {
            return total + calculateLineSubtotal(item);
        }, 0)
    );

    const totalQuantity = computed(() =>
        items.value.reduce((sum, item) => {
            return sum + (Number(item.quantity) || 0);
        }, 0)
    );

    const isEmpty = computed(() => items.value.length === 0);

    const quantityByProductId = computed(() => {
        const map = {};
        for (const item of items.value) {
            map[item.id] = (map[item.id] || 0) + (Number(item.quantity) || 0);
        }
        return map;
    });

    function persistToStorage(nextItems) {
        if (!storage) {
            return;
        }

        if (!Array.isArray(nextItems) || nextItems.length === 0) {
            storage.removeItem(CART_STORAGE_KEY);
        } else {
            storage.setItem(CART_STORAGE_KEY, JSON.stringify(nextItems));
        }
    }

    function restoreFromStorage() {
        if (!storage) {
            return;
        }

        let raw = storage.getItem(CART_STORAGE_KEY);
        if (!raw) {
            const legacyRaw = storage.getItem(LEGACY_CART_STORAGE_KEY);
            if (legacyRaw) {
                raw = legacyRaw;
                storage.removeItem(LEGACY_CART_STORAGE_KEY);
            }
        }

        if (!raw) {
            return;
        }

        try {
            const parsed = JSON.parse(raw);
            if (Array.isArray(parsed)) {
                const cleaned = parsed.map(sanitizeCartItem).filter(Boolean);
                items.value = cleaned;
                selectedItemId.value = cleaned.length > 0 ? cleaned[cleaned.length - 1].line_key : null;
                persistToStorage(cleaned);
            } else {
                storage.removeItem(CART_STORAGE_KEY);
            }
        } catch (error) {
            storage.removeItem(CART_STORAGE_KEY);
        }
    }

    watch(
        items,
        (nextItems) => {
            pendingClientUuid.value = null;
            persistToStorage(nextItems);
        },
        { deep: true }
    );

    function findIndex(itemOrKeyOrId) {
        return findCartItemIndex(items.value, itemOrKeyOrId);
    }

    function addProduct(product, step = 1, addOptions = {}) {
        if (!product || product.id === undefined || product.id === null) {
            return null;
        }

        const increment = Math.max(1, Number.parseInt(step, 10) || 1);
        const productId = Number(product.id);
        const chosenUnit = addOptions.unit || resolveDefaultSaleUnit(product);
        const chosenVariant = addOptions.variant || null;
        const unitId = chosenUnit && chosenUnit.id ? Number(chosenUnit.id) : null;
        const unitName = chosenUnit ? String(chosenUnit.unit_name || '') : String(product.unit || '');
        const unitRatio = chosenUnit ? Math.max(1, Number.parseInt(chosenUnit.ratio, 10) || 1) : 1;
        const variantId = chosenVariant && chosenVariant.id ? Number(chosenVariant.id) : null;
        const variantLabel = chosenVariant ? String(chosenVariant.variant_label || '') : null;
        const variantBasePrice = chosenVariant
            ? Number(chosenVariant.effective_price ?? chosenVariant.price) || 0
            : null;
        const resolvedPrice =
            variantBasePrice !== null
                ? variantBasePrice * unitRatio
                : chosenUnit
                  ? Number(chosenUnit.effective_price ?? chosenUnit.price) || 0
                  : Number(product.product_price) || 0;

        const targetKey = buildCartLineKey(productId, unitId, variantId);
        const existingIndex = items.value.findIndex((entry) => entry.line_key === targetKey);

        if (existingIndex === -1) {
            const created = sanitizeCartItem({
                id: productId,
                quantity: increment,
                product_price: resolvedPrice,
                product_name: product.product_name,
                product_code: chosenVariant && chosenVariant.sku ? chosenVariant.sku : product.product_code,
                unit: unitName,
                product_unit_id: unitId,
                unit_name: unitName,
                unit_ratio: unitRatio,
                units: Array.isArray(product.units) ? product.units : [],
                variant_id: variantId,
                variant_label: variantLabel,
                variant_price: variantBasePrice,
                isShowNote: false,
                note: '',
                isShowDiscount: false,
                discount: { type: 'amount', value: 0 },
                product_is_discount: product.product_is_discount || 0,
                product_discount_percentage: product.product_discount_percentage || 0,
                product_discount_amount: product.product_discount_amount || 0,
            });
            items.value.push(created);
            selectedItemId.value = created.line_key;
            return created;
        }

        items.value[existingIndex].quantity += increment;
        if (Array.isArray(product.units) && product.units.length > 0) {
            items.value[existingIndex].units = product.units;
        }
        selectedItemId.value = items.value[existingIndex].line_key;
        return items.value[existingIndex];
    }

    function changeItemUnit(itemOrKeyOrId, nextUnitId) {
        const index = findIndex(itemOrKeyOrId);
        if (index === -1) {
            return null;
        }

        const current = items.value[index];
        const availableUnits = Array.isArray(current.units) ? current.units : [];
        const targetUnit = availableUnits.find((u) => Number(u.id) === Number(nextUnitId));
        if (!targetUnit) {
            return current;
        }

        const nextKey = buildCartLineKey(current.id, targetUnit.id, current.variant_id);
        if (nextKey === current.line_key) {
            return current;
        }

        const duplicateIndex = items.value.findIndex((entry, idx) => idx !== index && entry.line_key === nextKey);
        if (duplicateIndex !== -1) {
            items.value[duplicateIndex].quantity += current.quantity;
            const merged = items.value[duplicateIndex];
            items.value.splice(index, 1);
            selectedItemId.value = merged.line_key;
            return merged;
        }

        const nextRatio = Math.max(1, Number.parseInt(targetUnit.ratio, 10) || 1);
        current.product_unit_id = Number(targetUnit.id);
        current.unit = String(targetUnit.unit_name || '');
        current.unit_name = String(targetUnit.unit_name || '');
        current.unit_ratio = nextRatio;
        current.product_price =
            current.variant_id && current.variant_price !== null
                ? Number(current.variant_price) * nextRatio
                : Number(targetUnit.effective_price ?? targetUnit.price) || 0;
        current.line_key = nextKey;
        selectedItemId.value = nextKey;
        return current;
    }

    function selectItem(itemOrId) {
        const index = findIndex(itemOrId);
        if (index !== -1) {
            selectedItemId.value = items.value[index].line_key;
        }
    }

    function increaseItem(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }
        items.value[index].quantity += 1;
        selectedItemId.value = items.value[index].line_key;
    }

    function decreaseItem(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }

        const nextQty = items.value[index].quantity - 1;
        if (nextQty <= 0) {
            removeItem(items.value[index]);
        } else {
            items.value[index].quantity = nextQty;
            selectedItemId.value = items.value[index].line_key;
        }
    }

    function setItemQuantity(itemOrId, nextQty) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }

        const parsed = Number.parseInt(nextQty, 10);
        if (!Number.isFinite(parsed) || parsed <= 0) {
            items.value[index].quantity = 1;
        } else {
            items.value[index].quantity = parsed;
        }
        selectedItemId.value = items.value[index].line_key;
    }

    function removeItem(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }

        const removedKey = items.value[index].line_key;
        const removedId = items.value[index].id;
        items.value.splice(index, 1);

        if (selectedItemId.value === removedKey || selectedItemId.value === removedId) {
            selectedItemId.value =
                items.value.length > 0 ? items.value[Math.min(index, items.value.length - 1)].line_key : null;
        }
    }

    function toggleNote(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }
        items.value[index].isShowNote = !items.value[index].isShowNote;
        selectedItemId.value = items.value[index].line_key;
    }

    function updateNote(itemOrId, note) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }
        items.value[index].note = typeof note === 'string' ? note : '';
    }

    function toggleDiscount(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }
        items.value[index].isShowDiscount = !items.value[index].isShowDiscount;
        selectedItemId.value = items.value[index].line_key;
    }

    function updateDiscount(itemOrId, nextDiscount) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }
        items.value[index].discount = sanitizeDiscount(nextDiscount);
    }

    function getItemByProductId(productId) {
        const index = findIndex(productId);
        return index === -1 ? undefined : items.value[index];
    }

    function getProductQuantity(productId) {
        return quantityByProductId.value[Number(productId)] || 0;
    }

    function ensureClientUuid() {
        if (!pendingClientUuid.value) {
            pendingClientUuid.value = generateClientUuid();
        }
        return pendingClientUuid.value;
    }

    function buildCheckoutItemsPayload(includeDiscounts = true) {
        return items.value.map((item) => {
            const payload = {
                product_id: item.id,
                quantity: item.quantity,
                note: item.note && item.note.trim() !== '' ? item.note.trim() : null,
            };

            if (item.product_unit_id) {
                payload.product_unit_id = Number(item.product_unit_id);
            }

            if (item.variant_id) {
                payload.variant_id = Number(item.variant_id);
            }

            if (includeDiscounts && item.discount && Number(item.discount.value) > 0) {
                payload.discount = {
                    type: item.discount.type === 'percent' ? 'percent' : 'amount',
                    value: Number(item.discount.value),
                };
            }

            return payload;
        });
    }

    function clearCart() {
        items.value = [];
        selectedItemId.value = null;
        pendingClientUuid.value = null;
        if (storage) {
            storage.removeItem(CART_STORAGE_KEY);
        }
    }

    if (options.autoRestore !== false) {
        restoreFromStorage();
    }

    return {
        items,
        selectedItemId,
        pendingClientUuid,
        totalPrice,
        totalQuantity,
        quantityItem: totalQuantity,
        isEmpty,
        quantityByProductId,
        restoreFromStorage,
        addProduct,
        changeItemUnit,
        selectItem,
        increaseItem,
        decreaseItem,
        setItemQuantity,
        removeItem,
        toggleNote,
        updateNote,
        toggleDiscount,
        updateDiscount,
        getItemByProductId,
        getProductQuantity,
        ensureClientUuid,
        buildCheckoutItemsPayload,
        clearCart,
    };
}
