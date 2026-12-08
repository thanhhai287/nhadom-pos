export const SETTINGS_TAB_STORAGE_KEY = 'nhadom.settings.activeTab';

function parseErrorFieldNames(shell) {
    const raw = shell?.getAttribute('data-error-fields');
    if (!raw) {
        return [];
    }
    try {
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed.map((item) => String(item || '').trim()).filter(Boolean) : [];
    } catch (err) {
        return [];
    }
}

/**
 * Determine whether a settings panel contains any validation error indicator.
 * Ignores required-field asterisks (`<label>...<span class="text-danger">*</span></label>`)
 * and action buttons/icons.
 */
export function panelHasValidationError(panel, errorFieldNames = []) {
    if (!panel || typeof panel.querySelector !== 'function') {
        return false;
    }

    if (
        panel.querySelector(
            '.is-invalid, .invalid-feedback, [aria-invalid="true"], [data-field-error], [data-settings-error]'
        )
    ) {
        return true;
    }

    const dangerNodes = panel.querySelectorAll('.text-danger');
    for (const node of dangerNodes) {
        if (node.closest('label, button, a')) {
            continue;
        }
        const text = (node.textContent || '').trim();
        if (text && text !== '*') {
            return true;
        }
    }

    if (Array.isArray(errorFieldNames) && errorFieldNames.length > 0) {
        const namedControls = Array.from(panel.querySelectorAll('[name]'));
        for (const rawField of errorFieldNames) {
            const baseField = String(rawField).split('.')[0];
            if (!baseField) {
                continue;
            }
            const matched = namedControls.some((ctrl) => {
                const ctrlName = ctrl.getAttribute('name') || '';
                return (
                    ctrlName === rawField ||
                    ctrlName === baseField ||
                    ctrlName.startsWith(`${baseField}[`)
                );
            });
            if (matched) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Resolve a URL hash (e.g. `#tab-vietqr`, `#vietqr`, or `#tax-settings-card`) to a valid tab key.
 */
export function resolveTabKeyFromHash(hash, panelsByKey, doc = null) {
    const raw = String(hash || '').replace(/^#/, '').trim();
    if (!raw) {
        return '';
    }

    if (raw.startsWith('tab-')) {
        const stripped = raw.slice(4);
        if (panelsByKey.has(stripped)) {
            return stripped;
        }
    }

    if (panelsByKey.has(raw)) {
        return raw;
    }

    if (doc && typeof doc.getElementById === 'function') {
        const anchorTarget = doc.getElementById(raw);
        if (anchorTarget && typeof anchorTarget.closest === 'function') {
            const containingPanel = anchorTarget.closest('[data-settings-panel]');
            const key = containingPanel?.getAttribute('data-settings-panel') || '';
            if (key && panelsByKey.has(key)) {
                return key;
            }
        }
    }

    return '';
}

function readStoredTabKey(storage) {
    if (!storage || typeof storage.getItem !== 'function') {
        return '';
    }
    try {
        return String(storage.getItem(SETTINGS_TAB_STORAGE_KEY) || '').trim();
    } catch (err) {
        return '';
    }
}

function writeStoredTabKey(storage, key) {
    if (!storage || typeof storage.setItem !== 'function') {
        return;
    }
    try {
        storage.setItem(SETTINGS_TAB_STORAGE_KEY, key);
    } catch (err) {
        // Ignore storage quota / private mode failures
    }
}

/**
 * Initialize vertical tabbed Settings shell (`.nd-settings-shell` / `[data-settings-shell]`).
 * Priority order for initial tab:
 *   1. First panel containing a validation error (`.is-invalid`, `.invalid-feedback`, field error)
 *   2. URL hash (`#tab-<key>`, `#<key>`, or `#<anchor-inside-panel>`)
 *   3. `sessionStorage` remembered tab
 *   4. Default first tab
 */
export function initSettingsTabs(
    root = typeof document !== 'undefined' ? document : null,
    options = {}
) {
    if (!root || typeof root.querySelector !== 'function') {
        return null;
    }

    const doc = root.ownerDocument || root;
    const win = options.window || doc.defaultView || (typeof window !== 'undefined' ? window : null);
    const shell =
        typeof root.matches === 'function' && root.matches('[data-settings-shell]')
            ? root
            : root.querySelector('[data-settings-shell]');

    if (!shell) {
        return null;
    }

    // Accessing sessionStorage throws (SecurityError) when storage is blocked; this runs from the
    // shared app.js init block, so a throw here would also skip the initializers that follow it.
    let storage = null;
    if (options.storage !== undefined) {
        storage = options.storage;
    } else {
        try {
            storage = win?.sessionStorage || globalThis?.sessionStorage || null;
        } catch (_err) {
            storage = null;
        }
    }

    const tabs = Array.from(shell.querySelectorAll('[data-settings-tab]'));
    const panels = Array.from(shell.querySelectorAll('[data-settings-panel]'));
    if (tabs.length === 0 || panels.length === 0) {
        return null;
    }

    const tabsByKey = new Map();
    const panelsByKey = new Map();
    const tabKeys = [];

    for (const panel of panels) {
        const key = (panel.getAttribute('data-settings-panel') || '').trim();
        if (key) {
            panelsByKey.set(key, panel);
        }
    }

    for (const tab of tabs) {
        const key = (tab.getAttribute('data-settings-tab') || '').trim();
        if (key && panelsByKey.has(key)) {
            tabsByKey.set(key, tab);
            tabKeys.push(key);
        }
    }

    if (tabKeys.length === 0) {
        return null;
    }

    let activeKey = tabKeys[0];

    function syncHash(nextKey) {
        if (!win || !win.location) {
            return;
        }
        const targetHash = `#tab-${nextKey}`;
        if (win.location.hash === targetHash) {
            return;
        }
        if (win.history && typeof win.history.replaceState === 'function') {
            const baseUrl = `${win.location.pathname || ''}${win.location.search || ''}`;
            win.history.replaceState(null, '', `${baseUrl}${targetHash}`);
        } else {
            win.location.hash = targetHash;
        }
    }

    function activateTab(
        requestedKey,
        { updateHash = false, persist = true, focusTab = false } = {}
    ) {
        const nextKey = panelsByKey.has(requestedKey) ? requestedKey : tabKeys[0];
        activeKey = nextKey;

        for (const [key, tab] of tabsByKey.entries()) {
            const isSelected = key === nextKey;
            tab.classList.toggle('is-active', isSelected);
            tab.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            tab.setAttribute('tabindex', isSelected ? '0' : '-1');
            if (focusTab && isSelected && typeof tab.focus === 'function') {
                tab.focus();
            }
        }

        for (const [key, panel] of panelsByKey.entries()) {
            const isSelected = key === nextKey;
            panel.hidden = !isSelected;
            panel.classList.toggle('is-active', isSelected);
        }

        if (persist) {
            writeStoredTabKey(storage, nextKey);
        }

        if (updateHash) {
            syncHash(nextKey);
        }

        return nextKey;
    }

    const errorFieldNames = parseErrorFieldNames(shell);
    let initialKey = '';

    for (const key of tabKeys) {
        if (panelHasValidationError(panelsByKey.get(key), errorFieldNames)) {
            initialKey = key;
            break;
        }
    }

    let shouldSyncInitialHash = false;
    if (initialKey) {
        shouldSyncInitialHash = true;
    } else {
        const hashKey = resolveTabKeyFromHash(win?.location?.hash || '', panelsByKey, doc);
        if (hashKey) {
            initialKey = hashKey;
        } else {
            const storedKey = readStoredTabKey(storage);
            if (storedKey && panelsByKey.has(storedKey)) {
                initialKey = storedKey;
            } else {
                const defaultTab = tabs.find((t) => t.getAttribute('aria-selected') === 'true');
                const defaultKey = defaultTab?.getAttribute('data-settings-tab') || '';
                initialKey = panelsByKey.has(defaultKey) ? defaultKey : tabKeys[0];
            }
        }
    }

    if (shell.getAttribute('data-settings-tabs-ready') !== '1') {
        shell.setAttribute('data-settings-tabs-ready', '1');

        for (const [key, tab] of tabsByKey.entries()) {
            tab.addEventListener('click', (event) => {
                event.preventDefault();
                activateTab(key, { updateHash: true, persist: true, focusTab: false });
            });
        }

        const tablist = shell.querySelector('[role="tablist"]') || shell;
        tablist.addEventListener('keydown', (event) => {
            const targetTab = event.target?.closest?.('[data-settings-tab]');
            if (!targetTab) {
                return;
            }
            const currentKey = targetTab.getAttribute('data-settings-tab') || activeKey;
            const currentIndex = Math.max(0, tabKeys.indexOf(currentKey));
            let nextIndex = -1;

            if (event.key === 'ArrowDown' || event.key === 'ArrowRight') {
                nextIndex = (currentIndex + 1) % tabKeys.length;
            } else if (event.key === 'ArrowUp' || event.key === 'ArrowLeft') {
                nextIndex = (currentIndex - 1 + tabKeys.length) % tabKeys.length;
            } else if (event.key === 'Home') {
                nextIndex = 0;
            } else if (event.key === 'End') {
                nextIndex = tabKeys.length - 1;
            }

            if (nextIndex >= 0) {
                event.preventDefault();
                activateTab(tabKeys[nextIndex], {
                    updateHash: true,
                    persist: true,
                    focusTab: true,
                });
            }
        });

        for (const [key, panel] of panelsByKey.entries()) {
            panel.addEventListener('submit', () => {
                writeStoredTabKey(storage, key);
            });
        }

        if (win && typeof win.addEventListener === 'function') {
            win.addEventListener('hashchange', () => {
                const hashKey = resolveTabKeyFromHash(win.location?.hash || '', panelsByKey, doc);
                if (hashKey && hashKey !== activeKey) {
                    activateTab(hashKey, { updateHash: false, persist: true, focusTab: false });
                }
            });
        }
    }

    activateTab(initialKey, {
        updateHash: shouldSyncInitialHash,
        persist: true,
        focusTab: false,
    });

    return {
        getActiveTab: () => activeKey,
        activateTab,
        tabKeys: [...tabKeys],
    };
}
