const DB_NAME = 'nhadom_pos_offline_db';
// v2: catalog cache no longer stores variant cost; cached v1 catalog data is wiped on upgrade.
const DB_VERSION = 2;

const STORE_PRODUCTS = 'products';
const STORE_CATEGORIES = 'categories';
const STORE_META = 'catalog_meta';
const STORE_ORDERS = 'offline_orders';

let dbPromise = null;
let sequenceCounter = 1;

// Graceful in-memory fallback only when IndexedDB global is absent (e.g. legacy jsdom unit tests)
const memoryFallback = {
    products: new Map(),
    categories: new Map(),
    meta: new Map(),
    orders: new Map(),
};

function hasNativeIndexedDb() {
    return typeof globalThis !== 'undefined' && Boolean(globalThis.indexedDB);
}

function toPlainObject(value) {
    if (value === undefined) {
        return null;
    }
    return JSON.parse(JSON.stringify(value));
}

function openPosDb() {
    if (!hasNativeIndexedDb()) {
        return Promise.resolve(null);
    }

    if (dbPromise) {
        return dbPromise;
    }

    dbPromise = new Promise((resolve, reject) => {
        const request = globalThis.indexedDB.open(DB_NAME, DB_VERSION);

        request.onupgradeneeded = (event) => {
            const db = request.result;
            const oldVersion = Number(event && event.oldVersion) || 0;

            if (!db.objectStoreNames.contains(STORE_PRODUCTS)) {
                db.createObjectStore(STORE_PRODUCTS, { keyPath: 'id' });
            }
            if (!db.objectStoreNames.contains(STORE_CATEGORIES)) {
                db.createObjectStore(STORE_CATEGORIES, { keyPath: 'id' });
            }
            if (!db.objectStoreNames.contains(STORE_META)) {
                db.createObjectStore(STORE_META, { keyPath: 'key' });
            }
            if (!db.objectStoreNames.contains(STORE_ORDERS)) {
                const orderStore = db.createObjectStore(STORE_ORDERS, { keyPath: 'client_uuid' });
                orderStore.createIndex('by_created_at', 'created_at', { unique: false });
            }

            // Wipe catalog caches written by older versions (they may contain variant cost data).
            // Offline orders are NEVER touched here: they are unsynced sales.
            if (oldVersion > 0 && oldVersion < 2 && request.transaction) {
                request.transaction.objectStore(STORE_PRODUCTS).clear();
                request.transaction.objectStore(STORE_CATEGORIES).clear();
                request.transaction.objectStore(STORE_META).clear();
            }
        };

        request.onsuccess = () => {
            const db = request.result;
            db.onversionchange = () => {
                db.close();
                dbPromise = null;
            };
            resolve(db);
        };

        request.onerror = () => {
            dbPromise = null;
            reject(request.error || new Error('Không thể mở cơ sở dữ liệu ngoại tuyến IndexedDB.'));
        };
    });

    return dbPromise;
}

function requestToPromise(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error || new Error('Thao tác IndexedDB thất bại.'));
    });
}

function transactionDone(tx) {
    return new Promise((resolve, reject) => {
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error || new Error('Giao dịch IndexedDB thất bại.'));
        tx.onabort = () => reject(tx.error || new Error('Giao dịch IndexedDB bị hủy.'));
    });
}

function normalizeOwnerId(value) {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    return String(value);
}

export async function saveCatalogToIndexedDb({
    products = [],
    categories = [],
    priceLists = [],
    promotions = [],
    ownerUserId = null,
} = {}) {
    const owner = normalizeOwnerId(ownerUserId);
    const plainProducts = toPlainObject(Array.isArray(products) ? products : []) || [];
    const plainCategories = toPlainObject(Array.isArray(categories) ? categories : []) || [];
    const plainPriceLists = toPlainObject(Array.isArray(priceLists) ? priceLists : []) || [];
    const plainPromotions = toPlainObject(Array.isArray(promotions) ? promotions : []) || [];
    const updatedAt = new Date().toISOString();

    const productOrder = plainProducts.map((item) => Number(item.id));
    const categoryOrder = plainCategories.map((item) => Number(item.id));

    const db = await openPosDb();
    if (!db) {
        memoryFallback.products.clear();
        for (const item of plainProducts) {
            memoryFallback.products.set(Number(item.id), item);
        }
        memoryFallback.categories.clear();
        for (const cat of plainCategories) {
            memoryFallback.categories.set(Number(cat.id), cat);
        }
        memoryFallback.meta.set('product_order', productOrder);
        memoryFallback.meta.set('category_order', categoryOrder);
        memoryFallback.meta.set('price_lists', plainPriceLists);
        memoryFallback.meta.set('promotions', plainPromotions);
        memoryFallback.meta.set('updated_at', updatedAt);
        memoryFallback.meta.set('owner_user_id', owner);
        return { updatedAt };
    }

    const tx = db.transaction([STORE_PRODUCTS, STORE_CATEGORIES, STORE_META], 'readwrite');
    const productStore = tx.objectStore(STORE_PRODUCTS);
    const categoryStore = tx.objectStore(STORE_CATEGORIES);
    const metaStore = tx.objectStore(STORE_META);

    productStore.clear();
    for (const product of plainProducts) {
        if (product && product.id !== undefined && product.id !== null) {
            productStore.put({ ...product, id: Number(product.id) });
        }
    }

    categoryStore.clear();
    for (const category of plainCategories) {
        if (category && category.id !== undefined && category.id !== null) {
            categoryStore.put({ ...category, id: Number(category.id) });
        }
    }

    metaStore.put({ key: 'product_order', value: productOrder });
    metaStore.put({ key: 'category_order', value: categoryOrder });
    metaStore.put({ key: 'price_lists', value: plainPriceLists });
    metaStore.put({ key: 'promotions', value: plainPromotions });
    metaStore.put({ key: 'updated_at', value: updatedAt });
    metaStore.put({ key: 'owner_user_id', value: owner });

    await transactionDone(tx);

    return { updatedAt };
}

export async function updateCachedProductsStock(products = []) {
    const plainProducts = toPlainObject(Array.isArray(products) ? products : []) || [];
    const db = await openPosDb();

    if (!db) {
        for (const item of plainProducts) {
            if (item && item.id !== undefined && item.id !== null) {
                memoryFallback.products.set(Number(item.id), item);
            }
        }
        return;
    }

    const tx = db.transaction([STORE_PRODUCTS], 'readwrite');
    const productStore = tx.objectStore(STORE_PRODUCTS);
    for (const item of plainProducts) {
        if (item && item.id !== undefined && item.id !== null) {
            productStore.put({ ...item, id: Number(item.id) });
        }
    }
    await transactionDone(tx);
}

function restoreOrderedList(records, orderedIds) {
    if (!Array.isArray(records) || records.length === 0) {
        return [];
    }
    if (!Array.isArray(orderedIds) || orderedIds.length === 0) {
        return records;
    }

    const byId = new Map(records.map((entry) => [Number(entry.id), entry]));
    const ordered = [];
    for (const id of orderedIds) {
        const numId = Number(id);
        if (byId.has(numId)) {
            ordered.push(byId.get(numId));
            byId.delete(numId);
        }
    }
    for (const remaining of byId.values()) {
        ordered.push(remaining);
    }
    return ordered;
}

const EMPTY_CATALOG = Object.freeze({
    products: [],
    categories: [],
    priceLists: [],
    promotions: [],
    updatedAt: null,
    hasCachedCatalog: false,
});

function emptyCatalog() {
    return { ...EMPTY_CATALOG, products: [], categories: [], priceLists: [], promotions: [] };
}

/**
 * When `ownerUserId` is given, a catalog cached by a different user is treated as absent.
 */
export async function loadCatalogFromIndexedDb({ ownerUserId = null } = {}) {
    const owner = normalizeOwnerId(ownerUserId);
    const db = await openPosDb();

    if (!db) {
        if (owner !== null && normalizeOwnerId(memoryFallback.meta.get('owner_user_id')) !== owner) {
            return emptyCatalog();
        }
        const products = restoreOrderedList(
            Array.from(memoryFallback.products.values()),
            memoryFallback.meta.get('product_order')
        );
        const categories = restoreOrderedList(
            Array.from(memoryFallback.categories.values()),
            memoryFallback.meta.get('category_order')
        );
        const priceLists = memoryFallback.meta.get('price_lists') || [];
        const promotions = memoryFallback.meta.get('promotions') || [];
        const updatedAt = memoryFallback.meta.get('updated_at') || null;
        const hasCachedCatalog = Boolean(updatedAt || products.length > 0 || categories.length > 0);

        return {
            products: toPlainObject(products) || [],
            categories: toPlainObject(categories) || [],
            priceLists: toPlainObject(priceLists) || [],
            promotions: toPlainObject(promotions) || [],
            updatedAt,
            hasCachedCatalog,
        };
    }

    const tx = db.transaction([STORE_PRODUCTS, STORE_CATEGORIES, STORE_META], 'readonly');
    const [rawProducts, rawCategories, rawMeta] = await Promise.all([
        requestToPromise(tx.objectStore(STORE_PRODUCTS).getAll()),
        requestToPromise(tx.objectStore(STORE_CATEGORIES).getAll()),
        requestToPromise(tx.objectStore(STORE_META).getAll()),
    ]);

    const metaMap = new Map(
        (Array.isArray(rawMeta) ? rawMeta : []).map((entry) => [entry.key, entry.value])
    );

    if (owner !== null && normalizeOwnerId(metaMap.get('owner_user_id')) !== owner) {
        return emptyCatalog();
    }

    const products = restoreOrderedList(rawProducts || [], metaMap.get('product_order'));
    const categories = restoreOrderedList(rawCategories || [], metaMap.get('category_order'));
    const priceLists = Array.isArray(metaMap.get('price_lists')) ? metaMap.get('price_lists') : [];
    const promotions = Array.isArray(metaMap.get('promotions')) ? metaMap.get('promotions') : [];
    const updatedAt = metaMap.get('updated_at') || null;
    const hasCachedCatalog = Boolean(updatedAt || products.length > 0 || categories.length > 0);

    return {
        products,
        categories,
        priceLists,
        promotions,
        updatedAt,
        hasCachedCatalog,
    };
}

function sortOfflineOrders(records) {
    return [...(Array.isArray(records) ? records : [])].sort((a, b) => {
        const timeA = Date.parse(a.created_at || '') || 0;
        const timeB = Date.parse(b.created_at || '') || 0;
        if (timeA !== timeB) {
            return timeA - timeB;
        }
        return (Number(a.sequence) || 0) - (Number(b.sequence) || 0);
    });
}

export async function enqueueOfflineOrder(orderRecord) {
    if (!orderRecord || !orderRecord.client_uuid) {
        throw new Error('Đơn hàng ngoại tuyến bắt buộc phải có client_uuid.');
    }

    const plain = toPlainObject(orderRecord);
    const normalized = {
        ...plain,
        client_uuid: String(plain.client_uuid),
        client_expected_total: Math.max(0, Math.round(Number(plain.client_expected_total) || 0)),
        status: plain.status || 'pending',
        created_at: plain.created_at || new Date().toISOString(),
        sequence: Number(plain.sequence) || sequenceCounter++,
    };

    const db = await openPosDb();
    if (!db) {
        const existing = memoryFallback.orders.get(normalized.client_uuid);
        const merged = existing
            ? { ...existing, ...normalized, sequence: existing.sequence }
            : normalized;
        memoryFallback.orders.set(normalized.client_uuid, merged);
        return toPlainObject(merged);
    }

    const tx = db.transaction([STORE_ORDERS], 'readwrite');
    const store = tx.objectStore(STORE_ORDERS);
    const existing = await requestToPromise(store.get(normalized.client_uuid));
    const merged = existing
        ? { ...existing, ...normalized, sequence: existing.sequence ?? normalized.sequence }
        : normalized;

    store.put(merged);
    await transactionDone(tx);

    return merged;
}

export async function getOfflineOrders() {
    const db = await openPosDb();
    if (!db) {
        return toPlainObject(sortOfflineOrders(Array.from(memoryFallback.orders.values()))) || [];
    }

    const tx = db.transaction([STORE_ORDERS], 'readonly');
    const records = await requestToPromise(tx.objectStore(STORE_ORDERS).getAll());
    return sortOfflineOrders(records);
}

export async function updateOfflineOrder(clientUuid, patch = {}) {
    if (!clientUuid) {
        return null;
    }

    const key = String(clientUuid);
    const plainPatch = toPlainObject(patch) || {};
    const db = await openPosDb();

    if (!db) {
        const existing = memoryFallback.orders.get(key);
        if (!existing) {
            return null;
        }
        const updated = { ...existing, ...plainPatch, client_uuid: key };
        memoryFallback.orders.set(key, updated);
        return toPlainObject(updated);
    }

    const tx = db.transaction([STORE_ORDERS], 'readwrite');
    const store = tx.objectStore(STORE_ORDERS);
    const existing = await requestToPromise(store.get(key));
    if (!existing) {
        await transactionDone(tx);
        return null;
    }

    const updated = { ...existing, ...plainPatch, client_uuid: key };
    store.put(updated);
    await transactionDone(tx);
    return updated;
}

export async function removeOfflineOrder(clientUuid) {
    if (!clientUuid) {
        return;
    }

    const key = String(clientUuid);
    const db = await openPosDb();
    if (!db) {
        memoryFallback.orders.delete(key);
        return;
    }

    const tx = db.transaction([STORE_ORDERS], 'readwrite');
    tx.objectStore(STORE_ORDERS).delete(key);
    await transactionDone(tx);
}

/**
 * Remove the cached catalog (products, categories, price lists, promotions) but keep
 * the offline order queue: queued orders are unsynced sales and must survive logout.
 */
export async function clearCatalogCache() {
    memoryFallback.products.clear();
    memoryFallback.categories.clear();
    memoryFallback.meta.clear();

    const db = await openPosDb();
    if (!db) {
        return;
    }

    const tx = db.transaction([STORE_PRODUCTS, STORE_CATEGORIES, STORE_META], 'readwrite');
    tx.objectStore(STORE_PRODUCTS).clear();
    tx.objectStore(STORE_CATEGORIES).clear();
    tx.objectStore(STORE_META).clear();
    await transactionDone(tx);
}

/**
 * Deletes the WHOLE offline database including unsynced orders. Test/maintenance helper only:
 * do not call on logout (use clearCatalogCache instead).
 */
export async function resetPosIndexedDb() {
    sequenceCounter = 1;
    memoryFallback.products.clear();
    memoryFallback.categories.clear();
    memoryFallback.meta.clear();
    memoryFallback.orders.clear();

    if (dbPromise) {
        try {
            const db = await dbPromise;
            if (db) {
                db.close();
            }
        } catch (err) {
            // Ignore close errors
        }
        dbPromise = null;
    }

    if (!hasNativeIndexedDb()) {
        return;
    }

    await new Promise((resolve) => {
        const req = globalThis.indexedDB.deleteDatabase(DB_NAME);
        req.onsuccess = () => resolve();
        req.onerror = () => resolve();
        req.onblocked = () => resolve();
    });
}
