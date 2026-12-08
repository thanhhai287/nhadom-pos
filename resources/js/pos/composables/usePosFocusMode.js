import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

export const POS_FOCUS_MODE_STORAGE_KEY = 'nhadom.pos.focus_mode';

function resolveStorage(customStorage) {
    if (customStorage) {
        return customStorage;
    }
    if (typeof window !== 'undefined' && window.localStorage) {
        return window.localStorage;
    }
    return null;
}

export function readStoredPosFocusMode(storage = resolveStorage()) {
    if (!storage || typeof storage.getItem !== 'function') {
        return false;
    }
    try {
        const raw = storage.getItem(POS_FOCUS_MODE_STORAGE_KEY);
        return raw === '1' || raw === 'true';
    } catch (_err) {
        return false;
    }
}

export function writeStoredPosFocusMode(enabled, storage = resolveStorage()) {
    if (!storage || typeof storage.setItem !== 'function') {
        return;
    }
    try {
        storage.setItem(POS_FOCUS_MODE_STORAGE_KEY, enabled ? '1' : '0');
    } catch (_err) {
        // Ignore storage quota / private mode errors
    }
}

export function syncPosBodyFocusClass(enabled, doc = typeof document !== 'undefined' ? document : null) {
    if (!doc || !doc.body || !doc.body.classList) {
        return;
    }
    doc.body.classList.toggle('pos-focus-mode', Boolean(enabled));
}

export function minimizeAdminSidebarForPos(doc = typeof document !== 'undefined' ? document : null) {
    if (!doc || typeof doc.getElementById !== 'function') {
        return;
    }
    const sidebar = doc.getElementById('sidebar');
    if (sidebar && sidebar.classList) {
        sidebar.classList.add('c-sidebar-minimized');
    }
}

export function usePosFocusMode({ storage } = {}) {
    const targetStorage = resolveStorage(storage);
    const isFocusMode = ref(readStoredPosFocusMode(targetStorage));

    function setFocusMode(nextValue) {
        const normalized = Boolean(nextValue);
        isFocusMode.value = normalized;
        writeStoredPosFocusMode(normalized, targetStorage);
        syncPosBodyFocusClass(normalized);
    }

    function toggleFocusMode() {
        setFocusMode(!isFocusMode.value);
    }

    watch(isFocusMode, (enabled) => {
        syncPosBodyFocusClass(enabled);
    });

    onMounted(() => {
        minimizeAdminSidebarForPos();
        syncPosBodyFocusClass(isFocusMode.value);
    });

    onBeforeUnmount(() => {
        syncPosBodyFocusClass(false);
    });

    return {
        isFocusMode,
        setFocusMode,
        toggleFocusMode,
    };
}
