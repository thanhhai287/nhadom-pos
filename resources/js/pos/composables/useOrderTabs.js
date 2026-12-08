import { computed, ref, watch } from 'vue';
import {
    CART_STORAGE_KEY,
    LEGACY_CART_STORAGE_KEY,
    applyWholesaleToCartItem,
    buildCartLineKey,
    calculateDiscountAmount,
    calculateLineSubtotal,
    computeVariantUnitPrice,
    findCartItemIndex,
    generateClientUuid,
    isDiscountInvalid,
    resolveCatalogLinePrice,
    resolveDefaultSaleUnit,
    resolveVariantBasePrice,
    sanitizeCartItem,
    sanitizeDiscount,
} from './useCart';
import { evaluateCartPromotions } from './usePromotions';

export const TABS_STORAGE_KEY = 'nhadom.pos.tabs.v1';
export const POS_WINDOW_ID_STORAGE_KEY = 'nhadom.pos.window.v1';
export const MAX_POS_TABS = 10;

/**
 * localStorage key of the POS tabs/carts, scoped per logged-in user so carts never leak
 * between cashiers sharing a device.
 */
export function buildTabsStorageKey(userId = null) {
    const normalized = userId === null || userId === undefined || userId === '' ? null : String(userId);
    return normalized ? `${TABS_STORAGE_KEY}:u${normalized}` : TABS_STORAGE_KEY;
}

/**
 * Stable id of this browser tab/window (sessionStorage survives reloads but is not shared
 * between windows). Used so that two POS windows never reuse the same checkout client_uuid.
 */
export function getPosWindowId(customSessionStorage = null) {
    let store = customSessionStorage;
    if (!store && typeof window !== 'undefined') {
        try {
            store = window.sessionStorage;
        } catch (err) {
            store = null;
        }
    }
    try {
        let id = store ? store.getItem(POS_WINDOW_ID_STORAGE_KEY) : null;
        if (!id) {
            id = generateClientUuid();
            if (store) {
                store.setItem(POS_WINDOW_ID_STORAGE_KEY, id);
            }
        }
        return id;
    } catch (err) {
        return generateClientUuid();
    }
}

export const DEFAULT_WALK_IN_CUSTOMER = Object.freeze({
    id: 1,
    customer_name: 'Khách lẻ',
    customer_phone: '',
    phone_normalized: null,
    customer_group_id: null,
    customer_group_name: null,
    customer_group_discount_percent: 0,
    points: 0,
    debt_amount: 0,
    credit_limit_amount: null,
    credit_limit_days: null,
    credit_limit_mode: 'block',
    has_unpaid_invoice: false,
    oldest_debt_days: 0,
    is_overdue: false,
});

function cloneWalkInCustomer() {
    return { ...DEFAULT_WALK_IN_CUSTOMER };
}

export function sanitizeTabCustomer(raw) {
    if (!raw || typeof raw !== 'object' || !raw.id) {
        return cloneWalkInCustomer();
    }

    const id = Number(raw.id) || 1;
    const isReal = id > 1;

    return {
        id,
        customer_name: String(raw.customer_name || 'Khách lẻ'),
        customer_phone: raw.customer_phone ? String(raw.customer_phone) : '',
        phone_normalized: raw.phone_normalized ? String(raw.phone_normalized) : null,
        customer_group_id: raw.customer_group_id ? Number(raw.customer_group_id) : null,
        customer_group_name: raw.customer_group_name ? String(raw.customer_group_name) : null,
        customer_group_discount_percent: isReal
            ? Math.max(0, Math.min(100, Number.parseInt(raw.customer_group_discount_percent, 10) || 0))
            : 0,
        points: isReal ? Math.max(0, Number.parseInt(raw.points, 10) || 0) : 0,
        debt_amount: isReal ? Math.max(0, Math.round(Number(raw.debt_amount) || 0)) : 0,
        credit_limit_amount:
            raw.credit_limit_amount !== null && raw.credit_limit_amount !== undefined && raw.credit_limit_amount !== ''
                ? Math.round(Number(raw.credit_limit_amount))
                : null,
        credit_limit_days:
            raw.credit_limit_days !== null && raw.credit_limit_days !== undefined && raw.credit_limit_days !== ''
                ? Math.round(Number(raw.credit_limit_days))
                : null,
        credit_limit_mode: raw.credit_limit_mode === 'warn' ? 'warn' : 'block',
        has_unpaid_invoice: Boolean(raw.has_unpaid_invoice),
        oldest_debt_days: Math.max(0, Math.round(Number(raw.oldest_debt_days) || 0)),
        is_overdue: Boolean(raw.is_overdue),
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

export function sanitizeTabVoucher(raw) {
    if (!raw || typeof raw !== 'object' || !raw.code) {
        return null;
    }

    const code = String(raw.code).trim().toUpperCase();
    if (!code) {
        return null;
    }

    return {
        voucher_id: raw.voucher_id ? Number(raw.voucher_id) : null,
        code,
        name: String(raw.name || code),
        discount_type: raw.discount_type === 'percent' ? 'percent' : 'amount',
        discount_value: Math.max(0, Number(raw.discount_value) || 0),
        max_discount_amount:
            raw.max_discount_amount !== null && raw.max_discount_amount !== undefined && raw.max_discount_amount !== ''
                ? Math.max(0, Math.round(Number(raw.max_discount_amount)))
                : null,
        min_order_amount: Math.max(0, Math.round(Number(raw.min_order_amount) || 0)),
        is_stackable: raw.is_stackable !== undefined ? Boolean(raw.is_stackable) : true,
    };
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
        customPromotionIds: Array.isArray(overrides.customPromotionIds)
            ? overrides.customPromotionIds.map((id) => Number(id)).filter((id) => id > 0)
            : null,
        appliedVoucher: sanitizeTabVoucher(overrides.appliedVoucher),
        client_uuid: overrides.client_uuid || generateClientUuid(),
        selectedItemId:
            overrides.selectedItemId ??
            (sanitizedItems.length > 0 ? sanitizedItems[sanitizedItems.length - 1].line_key : null),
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
    const scopedUserId =
        options.userId === null || options.userId === undefined || options.userId === ''
            ? null
            : String(options.userId);
    const storageKey = buildTabsStorageKey(scopedUserId);
    const windowId = options.windowId || getPosWindowId(options.sessionStorage || null);
    const tabs = ref([createBlankTab(1)]);
    const activeTabId = ref(tabs.value[0].id);
    const pendingCloseTabId = ref(null);
    const priceLists = ref(Array.isArray(options.priceLists) ? options.priceLists : []);
    const promotions = ref(Array.isArray(options.promotions) ? options.promotions : []);
    const catalogProductLookup = ref(options.productLookup && typeof options.productLookup === 'object' ? options.productLookup : {});

    function setPromotions(nextPromos) {
        promotions.value = Array.isArray(nextPromos) ? nextPromos : [];
    }

    function setCatalogProductsForPromotions(productsArray) {
        const map = {};
        if (Array.isArray(productsArray)) {
            for (const p of productsArray) {
                if (p && p.id) {
                    map[Number(p.id)] = p;
                }
            }
        }
        catalogProductLookup.value = map;
    }

    function recalculateTabPricing(tab) {
        if (!tab || !Array.isArray(tab.items)) {
            return;
        }
        for (const item of tab.items) {
            applyWholesaleToCartItem(item, tab.customer, priceLists.value);
        }
    }

    function setPriceLists(nextLists) {
        priceLists.value = Array.isArray(nextLists) ? nextLists : [];
        for (const tab of tabs.value) {
            recalculateTabPricing(tab);
        }
    }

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

    const manualOrderDiscountAmount = computed(() =>
        calculateDiscountAmount(itemsSubtotal.value, orderDiscount.value)
    );

    const groupDiscountPercent = computed(() =>
        Number(customer.value?.id) > 1
            ? Math.max(0, Math.min(100, Number.parseInt(customer.value?.customer_group_discount_percent, 10) || 0))
            : 0
    );

    const groupDiscountAmount = computed(() =>
        groupDiscountPercent.value > 0
            ? Math.round((itemsSubtotal.value * groupDiscountPercent.value) / 100)
            : 0
    );

    const isGroupDiscountApplied = computed(
        () => groupDiscountAmount.value > 0 && groupDiscountAmount.value > manualOrderDiscountAmount.value
    );

    const orderDiscountAmount = computed(() =>
        Math.max(manualOrderDiscountAmount.value, groupDiscountAmount.value)
    );

    const appliedVoucher = computed(() =>
        activeTab.value && activeTab.value.appliedVoucher ? activeTab.value.appliedVoucher : null
    );

    const isVoucherBelowMinOrder = computed(() =>
        Boolean(
            appliedVoucher.value &&
                itemsSubtotal.value < (Number(appliedVoucher.value.min_order_amount) || 0)
        )
    );

    const isNonStackableVoucherActive = computed(() =>
        Boolean(
            appliedVoucher.value &&
                !isVoucherBelowMinOrder.value &&
                appliedVoucher.value.is_stackable === false
        )
    );

    const rawPromotionEvaluation = computed(() =>
        evaluateCartPromotions({
            items: items.value,
            customer: customer.value,
            promotions: promotions.value,
            selectedPromotionIds: activeTab.value?.customPromotionIds ?? null,
            maxDiscountCap: Math.max(0, itemsSubtotal.value - orderDiscountAmount.value),
            productLookup: catalogProductLookup.value,
        })
    );

    const eligiblePromotions = computed(() => rawPromotionEvaluation.value.eligiblePromotions);
    const appliedPromotions = computed(() =>
        isNonStackableVoucherActive.value ? [] : rawPromotionEvaluation.value.appliedPromotions
    );
    const promotionDiscountAmount = computed(() =>
        isNonStackableVoucherActive.value ? 0 : rawPromotionEvaluation.value.totalDiscountAmount
    );
    const promotionGiftItems = computed(() =>
        isNonStackableVoucherActive.value ? [] : rawPromotionEvaluation.value.giftItems
    );

    const voucherDiscountAmount = computed(() => {
        if (!appliedVoucher.value || isVoucherBelowMinOrder.value || items.value.length === 0) {
            return 0;
        }

        // 1:1 with SaleService + PromotionEngine::evaluateVoucher():
        // stackable -> % of the payable after order discount & promotions;
        // non-stackable -> % of the items subtotal (promotions dropped), then capped by the payable.
        const payable = Math.max(
            0,
            itemsSubtotal.value - orderDiscountAmount.value - promotionDiscountAmount.value
        );
        if (payable <= 0) {
            return 0;
        }

        const v = appliedVoucher.value;
        const discountBase = v.is_stackable === false ? Math.max(0, itemsSubtotal.value) : payable;
        let disc =
            v.discount_type === 'percent'
                ? Math.round((discountBase * Math.min(100, Number(v.discount_value) || 0)) / 100)
                : Math.round(Number(v.discount_value) || 0);

        if (v.max_discount_amount && v.max_discount_amount > 0) {
            disc = Math.min(disc, v.max_discount_amount);
        }

        disc = Math.max(0, Math.min(discountBase, disc));
        return Math.min(payable, disc);
    });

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
        Math.max(
            0,
            itemsSubtotal.value -
                orderDiscountAmount.value -
                promotionDiscountAmount.value -
                voucherDiscountAmount.value
        )
    );

    const totalQuantity = computed(() =>
        items.value.reduce((sum, item) => {
            return sum + (Number(item.quantity) || 0);
        }, 0)
    );

    const quantityByProductId = computed(() => {
        const map = {};
        for (const item of items.value) {
            map[item.id] = (map[item.id] || 0) + (Number(item.quantity) || 0);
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
            tabs: tabs.value.map((tab) => ({ ...tab, uuid_window: windowId })),
        };
        try {
            storage.setItem(storageKey, JSON.stringify(payload));
        } catch (err) {
            // Ignore quota / private mode errors
        }
    }

    function restoreFromStorage() {
        if (!storage) {
            return;
        }

        if (storageKey !== TABS_STORAGE_KEY) {
            // Unscoped carts from before per-user scoping cannot be attributed to a user: drop them.
            storage.removeItem(TABS_STORAGE_KEY);
            storage.removeItem(CART_STORAGE_KEY);
            storage.removeItem(LEGACY_CART_STORAGE_KEY);
        }

        const savedTabsRaw = storage.getItem(storageKey);
        if (savedTabsRaw) {
            try {
                const parsed = JSON.parse(savedTabsRaw);
                const rawTabs = Array.isArray(parsed) ? parsed : parsed?.tabs;

                if (Array.isArray(rawTabs) && rawTabs.length > 0) {
                    const restored = rawTabs.slice(0, MAX_POS_TABS).map((entry, idx) => {
                        const num = Number(entry.number) > 0 ? Number(entry.number) : idx + 1;
                        // A checkout client_uuid persisted by ANOTHER POS window must never be reused
                        // here, otherwise both windows would submit the same idempotency key.
                        const ownUuid = entry && entry.uuid_window === windowId ? entry.client_uuid : null;
                        return createBlankTab(num, { ...entry, client_uuid: ownUuid || undefined });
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
                storage.removeItem(storageKey);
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
        target.customPromotionIds = null;
        target.appliedVoucher = null;
        target.selectedItemId = null;
        target.client_uuid = generateClientUuid();
    }

    function findItemIndexInActive(itemOrKeyOrId) {
        if (!activeTab.value) {
            return -1;
        }
        return findCartItemIndex(activeTab.value.items, itemOrKeyOrId);
    }

    function addProduct(product, step = 1, addOptions = {}) {
        if (!activeTab.value || !product || product.id === undefined || product.id === null) {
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
        const variantBasePrice = resolveVariantBasePrice(chosenVariant);
        const resolvedPrice = resolveCatalogLinePrice(product, chosenUnit, chosenVariant);

        const targetKey = buildCartLineKey(productId, unitId, variantId);
        const existingIndex = activeTab.value.items.findIndex((entry) => entry.line_key === targetKey);

        if (existingIndex === -1) {
            const created = sanitizeCartItem({
                id: productId,
                category_id: product.category_id || 0,
                quantity: increment,
                product_price: resolvedPrice,
                retail_price: resolvedPrice,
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
            applyWholesaleToCartItem(created, activeTab.value.customer, priceLists.value);
            activeTab.value.items.push(created);
            activeTab.value.selectedItemId = created.line_key;
            refreshActiveTabClientUuid();
            return created;
        }

        activeTab.value.items[existingIndex].quantity += increment;
        if (Array.isArray(product.units) && product.units.length > 0) {
            activeTab.value.items[existingIndex].units = product.units;
        }
        applyWholesaleToCartItem(
            activeTab.value.items[existingIndex],
            activeTab.value.customer,
            priceLists.value
        );
        activeTab.value.selectedItemId = activeTab.value.items[existingIndex].line_key;
        refreshActiveTabClientUuid();
        return activeTab.value.items[existingIndex];
    }

    function changeItemUnit(itemOrKeyOrId, nextUnitId) {
        const index = findItemIndexInActive(itemOrKeyOrId);
        if (index === -1 || !activeTab.value) {
            return null;
        }

        const current = activeTab.value.items[index];
        const availableUnits = Array.isArray(current.units) ? current.units : [];
        const targetUnit = availableUnits.find((u) => Number(u.id) === Number(nextUnitId));
        if (!targetUnit) {
            return current;
        }

        const nextKey = buildCartLineKey(current.id, targetUnit.id, current.variant_id);
        if (nextKey === current.line_key) {
            return current;
        }

        const duplicateIndex = activeTab.value.items.findIndex(
            (entry, idx) => idx !== index && entry.line_key === nextKey
        );

        if (duplicateIndex !== -1) {
            activeTab.value.items[duplicateIndex].quantity += current.quantity;
            const merged = activeTab.value.items[duplicateIndex];
            applyWholesaleToCartItem(merged, activeTab.value.customer, priceLists.value);
            activeTab.value.items.splice(index, 1);
            activeTab.value.selectedItemId = merged.line_key;
            refreshActiveTabClientUuid();
            return merged;
        }

        const nextRatio = Math.max(1, Number.parseInt(targetUnit.ratio, 10) || 1);
        const nextRetailPrice =
            current.variant_id && current.variant_price !== null
                ? computeVariantUnitPrice(current, current.variant_price, nextRatio)
                : Number(targetUnit.effective_price ?? targetUnit.price) || 0;
        current.product_unit_id = Number(targetUnit.id);
        current.unit = String(targetUnit.unit_name || '');
        current.unit_name = String(targetUnit.unit_name || '');
        current.unit_ratio = nextRatio;
        current.retail_price = nextRetailPrice;
        current.product_price = nextRetailPrice;
        current.line_key = nextKey;
        applyWholesaleToCartItem(current, activeTab.value.customer, priceLists.value);
        activeTab.value.selectedItemId = nextKey;
        refreshActiveTabClientUuid();
        return current;
    }

    function selectItem(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index !== -1 && activeTab.value) {
            activeTab.value.selectedItemId = activeTab.value.items[index].line_key;
        }
    }

    function increaseItem(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }
        activeTab.value.items[index].quantity += 1;
        applyWholesaleToCartItem(activeTab.value.items[index], activeTab.value.customer, priceLists.value);
        activeTab.value.selectedItemId = activeTab.value.items[index].line_key;
        refreshActiveTabClientUuid();
    }

    function decreaseItem(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }

        const nextQty = activeTab.value.items[index].quantity - 1;
        if (nextQty <= 0) {
            removeItem(activeTab.value.items[index]);
        } else {
            activeTab.value.items[index].quantity = nextQty;
            applyWholesaleToCartItem(activeTab.value.items[index], activeTab.value.customer, priceLists.value);
            activeTab.value.selectedItemId = activeTab.value.items[index].line_key;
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
        applyWholesaleToCartItem(activeTab.value.items[index], activeTab.value.customer, priceLists.value);
        activeTab.value.selectedItemId = activeTab.value.items[index].line_key;
        refreshActiveTabClientUuid();
    }

    function removeItem(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }

        const removedKey = activeTab.value.items[index].line_key;
        const removedId = activeTab.value.items[index].id;
        activeTab.value.items.splice(index, 1);

        if (activeTab.value.selectedItemId === removedKey || activeTab.value.selectedItemId === removedId) {
            const remaining = activeTab.value.items;
            activeTab.value.selectedItemId =
                remaining.length > 0 ? remaining[Math.min(index, remaining.length - 1)].line_key : null;
        }
        refreshActiveTabClientUuid();
    }

    function toggleNote(itemOrId) {
        const index = findItemIndexInActive(itemOrId);
        if (index === -1 || !activeTab.value) {
            return;
        }
        activeTab.value.items[index].isShowNote = !activeTab.value.items[index].isShowNote;
        activeTab.value.selectedItemId = activeTab.value.items[index].line_key;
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
        activeTab.value.selectedItemId = activeTab.value.items[index].line_key;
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
        recalculateTabPricing(activeTab.value);
        refreshActiveTabClientUuid();
    }

    function resetCustomerToWalkIn() {
        if (!activeTab.value) {
            return;
        }
        activeTab.value.customer = cloneWalkInCustomer();
        recalculateTabPricing(activeTab.value);
        refreshActiveTabClientUuid();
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

    function togglePromotionSelection(promoId) {
        if (!activeTab.value) {
            return;
        }
        const targetId = Number(promoId);
        if (!targetId) {
            return;
        }

        const currentIds = Array.isArray(activeTab.value.customPromotionIds)
            ? [...activeTab.value.customPromotionIds]
            : appliedPromotions.value.map((p) => Number(p.id));

        const idx = currentIds.indexOf(targetId);
        if (idx !== -1) {
            currentIds.splice(idx, 1);
        } else {
            currentIds.push(targetId);
        }

        activeTab.value.customPromotionIds = currentIds;
        refreshActiveTabClientUuid();
    }

    function resetPromotionSelectionToAuto() {
        if (!activeTab.value) {
            return;
        }
        activeTab.value.customPromotionIds = null;
        refreshActiveTabClientUuid();
    }

    function buildPromotionIdsPayload() {
        if (!activeTab.value || !Array.isArray(activeTab.value.customPromotionIds)) {
            return null;
        }
        return [...activeTab.value.customPromotionIds];
    }

    /**
     * Apply a validated voucher. Pass the id of the tab the validation was started from so a
     * response arriving after the cashier switched tabs never lands on the wrong order.
     */
    function setAppliedVoucher(voucherData, tabId = null) {
        const target = tabId ? tabs.value.find((tab) => tab.id === tabId) : activeTab.value;
        if (!target) {
            return false;
        }
        target.appliedVoucher = sanitizeTabVoucher(voucherData);
        target.client_uuid = generateClientUuid();
        return true;
    }

    /**
     * Re-price every cart line of every tab from a freshly loaded catalog (and price lists).
     * Returns the list of lines whose unit price changed so the UI can notify the cashier.
     */
    function reconcileCartWithCatalog(productsArray, reconcileOptions = {}) {
        if (Array.isArray(reconcileOptions.priceLists)) {
            priceLists.value = reconcileOptions.priceLists;
        }

        const byId = new Map();
        for (const product of Array.isArray(productsArray) ? productsArray : []) {
            if (product && product.id !== undefined && product.id !== null) {
                byId.set(Number(product.id), product);
            }
        }

        const changes = [];
        for (const tab of tabs.value) {
            let tabChanged = false;

            for (const item of tab.items) {
                const oldPrice = Math.round(Number(item.product_price) || 0);
                const product = byId.get(Number(item.id));

                if (product) {
                    const units = Array.isArray(product.units) ? product.units : [];
                    const unit = item.product_unit_id
                        ? units.find((u) => Number(u.id) === Number(item.product_unit_id)) || null
                        : null;
                    const variant = item.variant_id
                        ? (Array.isArray(product.variants) ? product.variants : []).find(
                              (v) => Number(v.id) === Number(item.variant_id)
                          ) || null
                        : null;
                    const unitMissing = Boolean(item.product_unit_id) && !unit;
                    const variantMissing = Boolean(item.variant_id) && !variant;

                    // A removed unit/variant is left untouched: the server rejects it with a clear message.
                    if (!unitMissing && !variantMissing) {
                        item.units = units;
                        item.product_is_discount = Number(product.product_is_discount) || 0;
                        item.product_discount_percentage = Number(product.product_discount_percentage) || 0;
                        item.product_discount_amount = Number(product.product_discount_amount) || 0;
                        if (variant) {
                            item.variant_price = resolveVariantBasePrice(variant);
                        }
                        item.retail_price = resolveCatalogLinePrice(product, unit, variant);
                    }
                }

                applyWholesaleToCartItem(item, tab.customer, priceLists.value);
                const newPrice = Math.round(Number(item.product_price) || 0);

                if (newPrice !== oldPrice) {
                    tabChanged = true;
                    changes.push({
                        tab_id: tab.id,
                        tab_label: tab.label,
                        line_key: item.line_key,
                        product_name: item.product_name,
                        variant_label: item.variant_label || null,
                        unit_name: item.unit_name || '',
                        old_price: oldPrice,
                        new_price: newPrice,
                    });
                }
            }

            if (tabChanged) {
                tab.client_uuid = generateClientUuid();
            }
        }

        return changes;
    }

    function clearAppliedVoucher() {
        if (!activeTab.value) {
            return;
        }
        activeTab.value.appliedVoucher = null;
        refreshActiveTabClientUuid();
    }

    function buildVoucherCodePayload() {
        if (!appliedVoucher.value || isVoucherBelowMinOrder.value) {
            return null;
        }
        return appliedVoucher.value.code;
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
        manualOrderDiscountAmount,
        groupDiscountPercent,
        groupDiscountAmount,
        isGroupDiscountApplied,
        orderDiscountAmount,
        eligiblePromotions,
        appliedPromotions,
        promotionDiscountAmount,
        promotionGiftItems,
        appliedVoucher,
        voucherDiscountAmount,
        isVoucherBelowMinOrder,
        hasInvalidDiscount,
        totalPrice,
        totalQuantity,
        quantityByProductId,
        getTabItemCount,
        storageKey,
        restoreFromStorage,
        addTab,
        switchTab,
        switchTabByIndex,
        requestCloseTab,
        confirmCloseTab,
        cancelCloseTab,
        clearTabAfterCheckout,
        addProduct,
        changeItemUnit,
        selectItem,
        increaseItem,
        decreaseItem,
        setItemQuantity,
        removeItem,
        toggleNote,
        updateNote,
        toggleItemDiscount,
        updateItemDiscount,
        priceLists,
        setPriceLists,
        promotions,
        setPromotions,
        setCatalogProductsForPromotions,
        togglePromotionSelection,
        resetPromotionSelectionToAuto,
        buildPromotionIdsPayload,
        setAppliedVoucher,
        clearAppliedVoucher,
        buildVoucherCodePayload,
        reconcileCartWithCatalog,
        recalculateTabPricing,
        setOrderDiscount,
        setCustomer,
        resetCustomerToWalkIn,
        ensureClientUuid,
        buildCheckoutItemsPayload,
        buildOrderDiscountPayload,
    };
}
