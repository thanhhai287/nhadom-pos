import { computed, ref, watch } from 'vue';
import {
    CART_STORAGE_KEY,
    LEGACY_CART_STORAGE_KEY,
    calculateDiscountAmount,
    calculateLineSubtotal,
    generateClientUuid,
    isDiscountInvalid,
    sanitizeCartItem,
    sanitizeDiscount,
} from './useCart';

export const TABS_STORAGE_KEY = 'nhadom.pos.tabs.v1';
export const MAX_POS_TABS = 10;

export const DEFAULT_WALK_IN_CUSTOMER = Object.freeze({
    id: 1,
    customer_name: 'Khách lẻ',
    customer_phone: '',
    phone_normalized: null,
});

function cloneWalkInCustomer() {
    return { ...DEFAULT_WALK_IN_CUSTOMER };
}

export function sanitizeTabCustomer(raw) {
    if (!raw || typeof raw !== 'object' || !raw.id) {
        return cloneWalkInCustomer();
    }

    return {
        id: Number(raw.id) || 1,
        customer_name: String(raw.customer_name || 'Khách lẻ'),
        customer_phone: raw.customer_phone ? String(raw.customer_phone) : '',
        phone_normalized: raw.phone_normalized ? String(raw.phone_normalized) : null,
    };
}

function pickNextTabNumber(existingTabs) {
    const used = new Set(existingTabs.map((tab) => Number(tab.number)).filter((n) => n > 0));
    let candidate = 1;
    while (used.has(candidate)) {
        candidate += 1;
    }
    return candidate;
}

function createBlankTab(number = 1, overrides = {}) {
    const sanitizedItems = Array.isArray(overrides.items)
        ? overrides.items.map(sanitizeCartItem).filter(Boolean)
        : [];

    return {
        id: overrides.id || generateClientUuid(),
        number,
        label: overrides.label || `Hóa đơn ${number}`,
        items: sanitizedItems,
        customer: sanitizeTabCustomer(overrides.customer),
        note: typeof overrides.note === 'string' ? overrides.note : '',
        orderDiscount: sanitizeDiscount(overrides.orderDiscount),
        client_uuid: overrides.client_uuid || generateClientUuid(),
        selectedItemId:
            overrides.selectedItemId ??
            (sanitizedItems.length > 0 ? sanitizedItems[sanitizedItems.length - 1].id : null),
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

export function useOrderTabs(options = {}) {
    const storage = resolveStorage(options.storage);
    const tabs = ref([createBlankTab(1)]);
    const activeTabId = ref(tabs.value[0].id);
    const pendingCloseTabId = ref(null);

    const activeTab = computed(() => {
        return tabs.value.find((tab) => tab.id === activeTabId.value) || tabs.value[0];
    });

    const pendingCloseTab = computed(() => {
        if (!pendingCloseTabId.value) {
            return null;
        }
        return tabs.value.find((tab) => tab.id === pendingCloseTabId.value) || null;
    });

    const canAddTab = computed(() => tabs.value.length < MAX_POS_TABS);

    const items = computed(() => (activeTab.value ? activeTab.value.items : []));
    const selectedItemId = computed(() => (activeTab.value ? activeTab.value.selectedItemId : null));
    const customer = computed(() =>
        activeTab.value ? activeTab.value.customer : cloneWalkInCustomer()
    );
    const orderNote = computed({
        get() {
            return activeTab.value ? activeTab.value.note : '';
        },
        set(val) {
            if (activeTab.value) {
                activeTab.value.note = typeof val === 'string' ? val : '';
            }
        },
    });

    const orderDiscount = computed({
        get() {
            return activeTab.value && activeTab.value.orderDiscount
                ? activeTab.value.orderDiscount
                : { type: 'amount', value: 0 };
        },
        set(val) {
            if (activeTab.value) {
                activeTab.value.orderDiscount = sanitizeDiscount(val);
            }
        },
    });

    const itemsSubtotal = computed(() =>
        items.value.reduce((total, item) => {
            return total + calculateLineSubtotal(item);
        }, 0)
    );

    const orderDiscountAmount = computed(() =>
        calculateDiscountAmount(itemsSubtotal.value, orderDiscount.value)
    );

    const hasInvalidDiscount = computed(() => {
        for (const item of items.value) {
            const lineGross = Math.round(Number(item.product_price) || 0) * Math.max(1, Number(item.quantity) || 1);
            if (isDiscountInvalid(lineGross, item.discount)) {
                return true;
            }
        }
        return isDiscountInvalid(itemsSubtotal.value, orderDiscount.value);
    });

    const totalPrice = computed(() =>
        Math.max(0, itemsSubtotal.value - orderDiscountAmount.value)
    );

    const totalQuantity = computed(() =>
        items.value.reduce((sum, item) => {
            return sum + (Number(item.quantity) || 0);
        }, 0)
    );

    const quantityByProductId = computed(() => {
        const map = {};
        for (const item of items.value) {
            map[item.id] = item.quantity;
        }
        return map;
    });

    function getTabItemCount(tab) {
        if (!tab || !Array.isArray(tab.items)) {
            return 0;
        }
        return tab.items.reduce((sum, entry) => sum + (Number(entry.quantity) || 0), 0);
    }

    function persistTabs() {
        if (!storage) {
            return;
        }

        const payload = {
            version: 1,
            activeTabId: activeTabId.value,
            tabs: tabs.value,
        };
        storage.setItem(TABS_STORAGE_KEY, JSON.stringify(payload));
    }

    function restoreFromStorage() {
        if (!storage) {
            return;
        }

        const savedTabsRaw = storage.getItem(TABS_STORAGE_KEY);
        if (savedTabsRaw) {
            try {
                const parsed = JSON.parse(savedTabsRaw);
                const rawTabs = Array.isArray(parsed) ? parsed : parsed?.tabs;

                if (Array.isArray(rawTabs) && rawTabs.length > 0) {
                    const restored = rawTabs.slice(0, MAX_POS_TABS).map((entry, idx) => {
                        const num = Number(entry.number) > 0 ? Number(entry.number) : idx + 1;
                        return createBlankTab(num, entry);
                    });

                    tabs.value = restored;
                    const desiredActive = parsed?.activeTabId;
                    activeTabId.value = restored.some((t) => t.id === desiredActive)
                        ? desiredActive
                        : restored[0].id;

                    storage.removeItem(CART_STORAGE_KEY);
                    storage.removeItem(LEGACY_CART_STORAGE_KEY);
                    persistTabs();
                    return;
                }
            } catch (error) {
                storage.removeItem(TABS_STORAGE_KEY);
            }
        }

        let legacyCartRaw = storage.getItem(CART_STORAGE_KEY);
        if (!legacyCartRaw) {
            legacyCartRaw = storage.getItem(LEGACY_CART_STORAGE_KEY);
        }

        if (legacyCartRaw) {
            try {
                const parsedLegacy = JSON.parse(legacyCartRaw);
                if (Array.isArray(parsedLegacy) && parsedLegacy.length > 0) {
                    const firstTab = createBlankTab(1, { items: parsedLegacy });
                    tabs.value = [firstTab];
                    activeTabId.value = firstTab.id;
                }
            } catch (error) {
                // ignore malformed legacy cart
            }
            storage.removeItem(CART_STORAGE_KEY);
            storage.removeItem(LEGACY_CART_STORAGE_KEY);
        }

        persistTabs();
    }

    watch(
        [tabs, activeTabId],
        () => {
            persistTabs();
        },
        { deep: true }
    );

    function refreshActiveTabClientUuid() {
        if (activeTab.value) {
            activeTab.value.client_uuid = generateClientUuid();
        }
    }

    function addTab() {
        if (tabs.value.length >= MAX_POS_TABS) {
            return { added: false, reason: 'max_tabs', tab: null };
        }

        const nextNumber = pickNextTabNumber(tabs.value);
        const created = createBlankTab(nextNumber);
        tabs.value.push(created);
        activeTabId.value = created.id;
        return { added: true, reason: null, tab: created };
    }

    function switchTab(tabId) {
        const found = tabs.value.find((tab) => tab.id === tabId);
        if (found) {
            activeTabId.value = found.id;
            return true;
        }
        return false;
    }

    function switchTabByIndex(index) {
        if (index >= 0 && index < tabs.value.length) {
            activeTabId.value = tabs.value[index].id;
            return true;
        }
        return false;
    }

    function requestCloseTab(tabId) {
        const target = tabs.value.find((tab) => tab.id === tabId);
        if (!target) {
            return { requiresConfirm: false, closed: false };
        }

        if (target.items.length > 0) {
            pendingCloseTabId.value = target.id;
            return { requiresConfirm: true, closed: false, tab: target };
        }

        confirmCloseTab(target.id);
        return { requiresConfirm: false, closed: true };
    }

    function confirmCloseTab(tabId = pendingCloseTabId.value) {
        const targetId = tabId || pendingCloseTabId.value;
        pendingCloseTabId.value = null;

        if (!targetId) {
            return false;
        }

        const index = tabs.value.findIndex((tab) => tab.id === targetId);
        if (index === -1) {
            return false;
        }

        if (tabs.value.length <= 1) {
            const resetTab = createBlankTab(1);
            tabs.value = [resetTab];
            activeTabId.value = resetTab.id;
            return true;
        }

        const wasActive = activeTabId.value === targetId;
        tabs.value.splice(index, 1);

        if (wasActive) {
            const nextIndex = Math.min(index, tabs.value.length - 1);
            activeTabId.value = tabs.value[nextIndex].id;
        }

        return true;
    }

    function cancelCloseTab() {
        pendingCloseTabId.value = null;
    }

    function clearTabAfterCheckout(tabId = activeTabId.value) {
        const target = tabs.value.find((tab) => tab.id === tabId);
        if (!target) {
            return;
        }

        target.items = [];
        target.customer = cloneWalkInCustomer();
        target.note = '';
        target.orderDiscount = { type: 'amount', value: 0 };
        target.selectedItemId = null;
        target.client_uuid = generateClientUuid();
    }

    function findItemIndexInActive(itemOrId) {
        if (!activeTab.value) {
            return -1;
        }
        const targetId =
            typeof itemOrId === 'object' && itemOrId !== null
                ? Number(itemOrId.id)
                : Number(itemOrId);
        return activeTab.value.items.findIndex((entry) => entry.id === targetId);
    }

    function addProduct(product, step = 1) {
        if (!activeTab.value || !product || product.id === undefined || product.id === null) {
            return null;
        }

        const increment = Math.max(1, Number.parseInt(step, 10) || 1);
        const productId = Number(product.id);
        const existingIndex = findItemIndexInActive(productId);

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
                isShowDiscount: false,
                discount: { type: 'amount', value: 0 },
                product_is_discount: product.product_is_discount || 0,
                product_discount_percentage: product.product_discount_percentage || 0,
                product_discount_amount: product.product_discount_amount || 0,
            });
            activeTab.value.items.push(created);
            activeTab.value.selectedItemId = productId;
            refreshActiveTabClientUuid();
            return created;
        }

        activeTab.value.items[existingIndex].quantity += increment;
        activeTab.value.selectedItemId = productId;
        refreshActiveTabClientUuid();
        return activeTab.value.items[existingIndex];
    }

    function selectItem(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index !== -1 && activeTab.value) {
            activeTab.value.selectedItemId = activeTab.value.items[index].id;
        }
    }

    function increaseItem(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }
        activeTab.value.items[index].quantity += 1;
        activeTab.value.selectedItemId = activeTab.value.items[index].id;
        refreshActiveTabClientUuid();
    }

    function decreaseItem(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }

        const nextQty = activeTab.value.items[index].quantity - 1;
        if (nextQty <= 0) {
            removeItem(activeTab.value.items[index].id);
        } else {
            activeTab.value.items[index].quantity = nextQty;
            activeTab.value.selectedItemId = activeTab.value.items[index].id;
            refreshActiveTabClientUuid();
        }
    }

    function setItemQuantity(itemOrId, nextQty) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }

        const parsed = Number.parseInt(nextQty, 10);
        activeTab.value.items[index].quantity = Number.isFinite(parsed) && parsed > 0 ? parsed : 1;
        activeTab.value.selectedItemId = activeTab.value.items[index].id;
        refreshActiveTabClientUuid();
    }

    function removeItem(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }

        const removedId = activeTab.value.items[index].id;
        activeTab.value.items.splice(index, 1);

        if (activeTab.value.selectedItemId === removedId) {
            const remaining = activeTab.value.items;
            activeTab.value.selectedItemId =
                remaining.length > 0 ? remaining[Math.min(index, remaining.length - 1)].id : null;
        }
        refreshActiveTabClientUuid();
    }

    function toggleNote(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }
        activeTab.value.items[index].isShowNote = !activeTab.value.items[index].isShowNote;
        activeTab.value.selectedItemId = activeTab.value.items[index].id;
    }

    function updateNote(itemOrId, note) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }
        activeTab.value.items[index].note = typeof note === 'string' ? note : '';
    }

    function toggleItemDiscount(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }
        activeTab.value.items[index].isShowDiscount = !activeTab.value.items[index].isShowDiscount;
        activeTab.value.selectedItemId = activeTab.value.items[index].id;
    }

    function updateItemDiscount(itemOrId, nextDiscount) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }
        activeTab.value.items[index].discount = sanitizeDiscount(nextDiscount);
        refreshActiveTabClientUuid();
    }

    function setOrderDiscount(nextDiscount) {
        if (!activeTab.value) {
            return;
        }
        activeTab.value.orderDiscount = sanitizeDiscount(nextDiscount);
        refreshActiveTabClientUuid();
    }

    function setCustomer(nextCustomer) {
        if (!activeTab.value) {
            return;
        }
        activeTab.value.customer = sanitizeTabCustomer(nextCustomer);
    }

    function resetCustomerToWalkIn() {
        if (!activeTab.value) {
            return;
        }
        activeTab.value.customer = cloneWalkInCustomer();
    }

    function ensureClientUuid() {
        if (!activeTab.value) {
            return generateClientUuid();
        }
        if (!activeTab.value.client_uuid) {
            activeTab.value.client_uuid = generateClientUuid();
        }
        return activeTab.value.client_uuid;
    }

    function buildCheckoutItemsPayload(includeDiscounts = true) {
        return items.value.map((item) => {
            const payload = {
                product_id: item.id,
                quantity: item.quantity,
                note: item.note && item.note.trim() !== '' ? item.note.trim() : null,
            };

            if (includeDiscounts && item.discount && Number(item.discount.value) > 0) {
                payload.discount = {
                    type: item.discount.type === 'percent' ? 'percent' : 'amount',
                    value: Number(item.discount.value),
                };
            }

            return payload;
        });
    }

    function buildOrderDiscountPayload(includeDiscounts = true) {
        if (!includeDiscounts || !orderDiscount.value || Number(orderDiscount.value.value) <= 0) {
            return null;
        }

        return {
            type: orderDiscount.value.type === 'percent' ? 'percent' : 'amount',
            value: Number(orderDiscount.value.value),
        };
    }

    if (options.autoRestore !== false) {
        restoreFromStorage();
    }

    return {
        tabs,
        activeTabId,
        activeTab,
        pendingCloseTabId,
        pendingCloseTab,
        canAddTab,
        items,
        selectedItemId,
        customer,
        orderNote,
        orderDiscount,
        itemsSubtotal,
        orderDiscountAmount,
        hasInvalidDiscount,
        totalPrice,
        totalQuantity,
        quantityByProductId,
        getTabItemCount,
        restoreFromStorage,
        addTab,
        switchTab,
        switchTabByIndex,
        requestCloseTab,
        confirmCloseTab,
        cancelCloseTab,
        clearTabAfterCheckout,
        addProduct,
        selectItem,
        increaseItem,
        decreaseItem,
        setItemQuantity,
        removeItem,
        toggleNote,
        updateNote,
        toggleItemDiscount,
        updateItemDiscount,
        setOrderDiscount,
        setCustomer,
        resetCustomerToWalkIn,
        ensureClientUuid,
        buildCheckoutItemsPayload,
        buildOrderDiscountPayload,
    };
}
