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

export function sanitizeCartItem(raw) {
    if (!raw || raw.id === undefined || raw.id === null) {
        return null;
    }

    return {
        id: Number(raw.id),
        quantity: Math.max(1, Number.parseInt(raw.quantity, 10) || 1),
        product_price: Number(raw.product_price) || 0,
        product_name: String(raw.product_name || ''),
        product_code: raw.product_code ? String(raw.product_code) : '',
        unit: raw.unit ? String(raw.unit) : '',
        isShowNote: Boolean(raw.isShowNote),
        note: typeof raw.note === 'string' ? raw.note : '',
        product_is_discount: Number(raw.product_is_discount) || 0,
        product_discount_percentage: Number(raw.product_discount_percentage) || 0,
        product_discount_amount: Number(raw.product_discount_amount) || 0,
    };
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
            return total + (Number(item.product_price) || 0) * (Number(item.quantity) || 0);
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
            map[item.id] = item.quantity;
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
                selectedItemId.value = cleaned.length > 0 ? cleaned[cleaned.length - 1].id : null;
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

    function findIndex(itemOrId) {
        const targetId = typeof itemOrId === 'object' && itemOrId !== null ? Number(itemOrId.id) : Number(itemOrId);
        return items.value.findIndex((entry) => entry.id === targetId);
    }

    function addProduct(product, step = 1) {
        if (!product || product.id === undefined || product.id === null) {
            return null;
        }

        const increment = Math.max(1, Number.parseInt(step, 10) || 1);
        const productId = Number(product.id);
        const existingIndex = findIndex(productId);

        if (existingIndex === -1) {
            const created = sanitizeCartItem({
                id: productId,
                quantity: increment,
                product_price: product.product_price,
                product_name: product.product_name,
                product_code: product.product_code,
                unit: product.unit,
                isShowNote: false,
                note: '',
                product_is_discount: product.product_is_discount || 0,
                product_discount_percentage: product.product_discount_percentage || 0,
                product_discount_amount: product.product_discount_amount || 0,
            });
            items.value.push(created);
            selectedItemId.value = productId;
            return created;
        }

        items.value[existingIndex].quantity += increment;
        selectedItemId.value = productId;
        return items.value[existingIndex];
    }

    function selectItem(itemOrId) {
        const index = findIndex(itemOrId);
        if (index !== -1) {
            selectedItemId.value = items.value[index].id;
        }
    }

    function increaseItem(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }
        items.value[index].quantity += 1;
        selectedItemId.value = items.value[index].id;
    }

    function decreaseItem(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }

        const nextQty = items.value[index].quantity - 1;
        if (nextQty <= 0) {
            removeItem(items.value[index].id);
        } else {
            items.value[index].quantity = nextQty;
            selectedItemId.value = items.value[index].id;
        }
    }

    function removeItem(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }

        const removedId = items.value[index].id;
        items.value.splice(index, 1);

        if (selectedItemId.value === removedId) {
            selectedItemId.value = items.value.length > 0 ? items.value[Math.min(index, items.value.length - 1)].id : null;
        }
    }

    function toggleNote(itemOrId) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }
        items.value[index].isShowNote = !items.value[index].isShowNote;
        selectedItemId.value = items.value[index].id;
    }

    function updateNote(itemOrId, note) {
        const index = findIndex(itemOrId);
        if (index === -1) {
            return;
        }
        items.value[index].note = typeof note === 'string' ? note : '';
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

    function buildCheckoutItemsPayload() {
        return items.value.map((item) => ({
            product_id: item.id,
            quantity: item.quantity,
            note: item.note && item.note.trim() !== '' ? item.note.trim() : null,
        }));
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
        selectItem,
        increaseItem,
        decreaseItem,
        removeItem,
        toggleNote,
        updateNote,
        getItemByProductId,
        getProductQuantity,
        ensureClientUuid,
        buildCheckoutItemsPayload,
        clearCart,
    };
}
