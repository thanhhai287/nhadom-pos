const ROUTE_KEYWORD_ALIASES = [
    { match: '/app/pos', keywords: 'pos thu ngan ban le tinh tien tai quay' },
    { match: '/stocktakes', keywords: 'kiem kho kiem ke dem ton can bang kho' },
    { match: '/cashbook', keywords: 'so quy phieu thu phieu chi tien mat ngan hang' },
    { match: '/reports/profit-loss', keywords: 'lai lo kqkd loi nhuan doanh thu chi phi' },
    { match: '/reports/end-of-day', keywords: 'cuoi ngay chot ca tong ket ngay' },
    { match: '/reports/inventory-movement', keywords: 'xnt xuat nhap ton ton kho' },
    { match: '/reports/hkd-ledger', keywords: 'hkd ho kinh doanh so sach thue' },
    { match: '/online-orders', keywords: 'don online don truc tuyen cua hang shop' },
    { match: '/shipments', keywords: 'van don giao hang ghn ghtk cod' },
    { match: '/einvoices', keywords: 'hoa don dien tu hddt' },
    { match: '/e-invoices', keywords: 'hoa don dien tu hddt' },
    { match: '/debts', keywords: 'cong no thu no tra no khach no' },
    { match: '/products/create', keywords: 'them san pham tao hang hoa moi' },
    { match: '/purchases/create', keywords: 'tao phieu nhap hang nhap kho' },
    { match: '/promotions', keywords: 'khuyen mai giam gia uu dai' },
    { match: '/vouchers', keywords: 'ma giam gia voucher coupon' },
    { match: '/settings', keywords: 'cai dat cau hinh vietqr mau in' },
];

/**
 * Normalize Vietnamese text into lowercase ASCII tokens (NFD accent strip + đ/Đ -> d).
 */
export function normalizeVietnameseSearch(input) {
    return String(input ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[đĐ]/g, 'd')
        .toLowerCase()
        .replace(/[^a-z0-9\s/+-]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function extractCleanText(element) {
    if (!element) {
        return '';
    }
    const clone = element.cloneNode(true);
    for (const badge of clone.querySelectorAll('.badge, kbd, [data-cmd-ignore]')) {
        badge.remove();
    }
    return (clone.textContent || '').replace(/\s+/g, ' ').trim();
}

function extractIconClass(element, fallback = 'bi-arrow-right-circle') {
    if (!element) {
        return fallback;
    }
    const iconEl = element.querySelector('i[class*="bi-"]');
    if (!iconEl) {
        return fallback;
    }
    const classes = Array.from(iconEl.classList).filter((cls) => cls === 'bi' || cls.startsWith('bi-'));
    return classes.length > 0 ? classes.join(' ') : fallback;
}

function normalizeHrefKey(href, baseOrigin = 'http://localhost') {
    if (!href) {
        return '';
    }
    try {
        const parsed = new URL(href, baseOrigin);
        return `${parsed.pathname}${parsed.search}`;
    } catch {
        return String(href).trim();
    }
}

function extraKeywordsForHref(hrefKey) {
    const extras = [];
    for (const entry of ROUTE_KEYWORD_ALIASES) {
        if (hrefKey.includes(entry.match)) {
            extras.push(entry.keywords);
        }
    }
    return extras.join(' ');
}

/**
 * Harvest navigable menu & quick-create items that the current user is authorized to see in DOM.
 */
export function collectCommandItems(doc = document) {
    const items = [];
    const seenHrefs = new Set();
    const origin = doc.defaultView?.location?.origin || 'http://localhost';

    const pushItem = ({ title, group, href, icon }) => {
        const cleanTitle = String(title || '').trim();
        const rawHref = String(href || '').trim();
        if (!cleanTitle || !rawHref || rawHref === '#' || rawHref.startsWith('javascript:')) {
            return;
        }
        const hrefKey = normalizeHrefKey(rawHref, origin);
        if (!hrefKey || seenHrefs.has(hrefKey)) {
            return;
        }
        seenHrefs.add(hrefKey);

        const cleanGroup = String(group || 'Điều hướng').trim();
        const titleNorm = normalizeVietnameseSearch(cleanTitle);
        const groupNorm = normalizeVietnameseSearch(cleanGroup);
        const aliasNorm = normalizeVietnameseSearch(extraKeywordsForHref(hrefKey));

        items.push({
            title: cleanTitle,
            group: cleanGroup,
            href: rawHref,
            icon: icon || 'bi bi-arrow-right-circle',
            titleNorm,
            searchNorm: `${titleNorm} ${groupNorm} ${aliasNorm}`.trim(),
        });
    };

    // 1. Harvest sidebar navigation links first (preserves logical business hierarchy)
    const sidebarNav = doc.querySelector('#sidebar .c-sidebar-nav');
    if (sidebarNav) {
        for (const topLi of sidebarNav.children) {
            if (!topLi.matches || !topLi.matches('.c-sidebar-nav-item')) {
                continue;
            }
            if (topLi.classList.contains('c-sidebar-nav-dropdown')) {
                const toggle = topLi.querySelector(':scope > a.c-sidebar-nav-dropdown-toggle');
                const groupName = extractCleanText(toggle) || 'Danh mục';
                const subLinks = topLi.querySelectorAll(':scope > ul.c-sidebar-nav-dropdown-items a.c-sidebar-nav-link[href]');
                for (const link of subLinks) {
                    pushItem({
                        title: extractCleanText(link),
                        group: groupName,
                        href: link.getAttribute('href'),
                        icon: extractIconClass(link, 'bi bi-dot'),
                    });
                }
            } else {
                const directLink = topLi.querySelector(':scope > a.c-sidebar-nav-link[href]');
                if (directLink) {
                    pushItem({
                        title: extractCleanText(directLink),
                        group: 'Điều hướng chính',
                        href: directLink.getAttribute('href'),
                        icon: extractIconClass(directLink, 'bi bi-house'),
                    });
                }
            }
        }
    }

    // 2. Harvest quick-create actions from Header (adds dedicated create routes not already in sidebar)
    for (const quickLink of doc.querySelectorAll('[data-quick-create-item][href]')) {
        pushItem({
            title: extractCleanText(quickLink),
            group: 'Tạo nhanh',
            href: quickLink.getAttribute('href'),
            icon: extractIconClass(quickLink, 'bi bi-plus-circle'),
        });
    }

    // 3. Fallback header POS / profile links if not already present
    const posCta = doc.querySelector('[data-testid="header-pos-cta"][href]');
    if (posCta) {
        pushItem({
            title: 'Bán hàng tại quầy (POS)',
            group: 'Bán hàng',
            href: posCta.getAttribute('href'),
            icon: 'bi bi-shop',
        });
    }

    const profileLink = doc.querySelector('.nd-user-dropdown a[href*="profile"]');
    if (profileLink) {
        pushItem({
            title: extractCleanText(profileLink) || 'Hồ sơ cá nhân',
            group: 'Tài khoản',
            href: profileLink.getAttribute('href'),
            icon: extractIconClass(profileLink, 'bi bi-person'),
        });
    }

    return items;
}

/**
 * Filter & rank command items against a Vietnamese accented or unaccented query.
 */
export function filterCommandItems(items, rawQuery) {
    const normalizedQuery = normalizeVietnameseSearch(rawQuery);
    if (!normalizedQuery) {
        return items.slice();
    }

    const queryTokens = normalizedQuery.split(' ').filter(Boolean);
    const scored = [];

    items.forEach((item, index) => {
        const matchesAllTokens = queryTokens.every((token) => item.searchNorm.includes(token));
        if (!matchesAllTokens) {
            return;
        }

        let score = 10;
        if (item.titleNorm === normalizedQuery) {
            score = 100;
        } else if (item.titleNorm.startsWith(normalizedQuery)) {
            score = 80;
        } else if (item.titleNorm.includes(normalizedQuery)) {
            score = 60;
        } else if (queryTokens.every((token) => item.titleNorm.includes(token))) {
            score = 40;
        }

        scored.push({ item, score, index });
    });

    scored.sort((a, b) => (b.score - a.score) || (a.index - b.index));
    return scored.map((entry) => entry.item);
}

function createPaletteElement(doc) {
    const root = doc.createElement('div');
    root.id = 'nd-command-palette';
    root.className = 'nd-cmd-palette';
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.setAttribute('aria-label', 'Bảng lệnh tìm nhanh chức năng');
    root.setAttribute('data-testid', 'command-palette-modal');
    root.hidden = true;

    root.innerHTML = `
        <div class="nd-cmd-palette__backdrop" data-command-palette-backdrop></div>
        <div class="nd-cmd-palette__dialog">
            <div class="nd-cmd-palette__search">
                <i class="bi bi-search nd-cmd-palette__search-icon" aria-hidden="true"></i>
                <input
                    type="text"
                    class="nd-cmd-palette__input"
                    data-testid="command-palette-input"
                    placeholder="Tìm nhanh chức năng (gõ có dấu hoặc không dấu: kiem kho, so quy, lai lo, pos...)"
                    autocomplete="off"
                    spellcheck="false"
                    aria-label="Từ khóa tìm nhanh chức năng"
                >
                <button
                    type="button"
                    class="nd-cmd-palette__esc-btn"
                    data-command-palette-close
                    aria-label="Đóng bảng lệnh nhanh"
                >Esc</button>
            </div>
            <ul class="nd-cmd-palette__list" role="listbox" data-testid="command-palette-results"></ul>
            <div class="nd-cmd-palette__footer">
                <span class="nd-cmd-palette__hint"><kbd>↑</kbd><kbd>↓</kbd> Di chuyển</span>
                <span class="nd-cmd-palette__hint"><kbd>Enter</kbd> Mở chức năng</span>
                <span class="nd-cmd-palette__hint"><kbd>Esc</kbd> Đóng</span>
                <span class="nd-cmd-palette__hint d-none d-sm-inline-flex"><kbd>Ctrl</kbd> + <kbd>K</kbd> Bật / tắt</span>
            </div>
        </div>
    `;

    doc.body.appendChild(root);
    return root;
}

/**
 * Initialize the global Ctrl+K / Cmd+K Command Palette on authenticated admin/POS layouts.
 */
export function initCommandPalette(doc = document, options = {}) {
    if (!doc || !doc.body) {
        return null;
    }

    const hasTrigger = Boolean(doc.querySelector('[data-command-palette-trigger]'));
    const hasSidebar = Boolean(doc.querySelector('#sidebar'));
    if (!hasTrigger && !hasSidebar) {
        return null;
    }

    if (doc.body.dataset.ndCommandPaletteMounted === '1' && doc.__ndCommandPaletteApi) {
        return doc.__ndCommandPaletteApi;
    }

    const navigate = typeof options.navigate === 'function'
        ? options.navigate
        : (href) => {
            if (doc.defaultView?.location) {
                doc.defaultView.location.assign(href);
            }
        };

    const existingModal = doc.getElementById('nd-command-palette');
    if (existingModal) {
        existingModal.remove();
    }

    const modalEl = createPaletteElement(doc);
    const inputEl = modalEl.querySelector('[data-testid="command-palette-input"]');
    const listEl = modalEl.querySelector('[data-testid="command-palette-results"]');
    const backdropEl = modalEl.querySelector('[data-command-palette-backdrop]');
    const closeBtn = modalEl.querySelector('[data-command-palette-close]');

    let allItems = [];
    let filteredItems = [];
    let activeIndex = 0;
    let lastFocusedElement = null;

    function renderResults() {
        listEl.innerHTML = '';

        if (filteredItems.length === 0) {
            const emptyLi = doc.createElement('li');
            emptyLi.className = 'nd-cmd-palette__empty';
            emptyLi.setAttribute('data-testid', 'command-palette-empty');
            emptyLi.textContent = 'Không tìm thấy chức năng phù hợp với từ khóa đã nhập.';
            listEl.appendChild(emptyLi);
            return;
        }

        const isUnfiltered = normalizeVietnameseSearch(inputEl.value) === '';
        let currentGroup = null;

        filteredItems.forEach((item, idx) => {
            if (isUnfiltered && item.group !== currentGroup) {
                currentGroup = item.group;
                const groupHeader = doc.createElement('li');
                groupHeader.className = 'nd-cmd-palette__group-title';
                groupHeader.setAttribute('role', 'presentation');
                groupHeader.textContent = currentGroup;
                listEl.appendChild(groupHeader);
            }

            const li = doc.createElement('li');
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', idx === activeIndex ? 'true' : 'false');

            const link = doc.createElement('a');
            link.href = item.href;
            link.className = `nd-cmd-palette__item${idx === activeIndex ? ' is-active' : ''}`;
            link.setAttribute('data-cmd-index', String(idx));

            const iconWrap = doc.createElement('span');
            iconWrap.className = 'nd-cmd-palette__item-icon';
            const iconEl = doc.createElement('i');
            iconEl.className = item.icon;
            iconEl.setAttribute('aria-hidden', 'true');
            iconWrap.appendChild(iconEl);

            const bodyWrap = doc.createElement('span');
            bodyWrap.className = 'nd-cmd-palette__item-body';

            const titleSpan = doc.createElement('span');
            titleSpan.className = 'nd-cmd-palette__item-title';
            titleSpan.textContent = item.title;

            const groupSpan = doc.createElement('span');
            groupSpan.className = 'nd-cmd-palette__item-group';
            groupSpan.textContent = item.group;

            bodyWrap.appendChild(titleSpan);
            bodyWrap.appendChild(groupSpan);

            const enterIcon = doc.createElement('i');
            enterIcon.className = 'bi bi-arrow-return-left nd-cmd-palette__item-enter';
            enterIcon.setAttribute('aria-hidden', 'true');

            link.appendChild(iconWrap);
            link.appendChild(bodyWrap);
            link.appendChild(enterIcon);

            link.addEventListener('mouseenter', () => {
                if (activeIndex !== idx) {
                    activeIndex = idx;
                    updateActiveClasses();
                }
            });

            link.addEventListener('click', (event) => {
                event.preventDefault();
                selectIndex(idx);
            });

            li.appendChild(link);
            listEl.appendChild(li);
        });

        scrollActiveIntoView();
    }

    function updateActiveClasses() {
        const options = listEl.querySelectorAll('li[role="option"]');
        options.forEach((li, idx) => {
            const isSelected = idx === activeIndex;
            li.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            const link = li.querySelector('.nd-cmd-palette__item');
            if (link) {
                link.classList.toggle('is-active', isSelected);
            }
        });
    }

    function scrollActiveIntoView() {
        const activeEl = listEl.querySelector('.nd-cmd-palette__item.is-active');
        if (activeEl && typeof activeEl.scrollIntoView === 'function') {
            activeEl.scrollIntoView({ block: 'nearest' });
        }
    }

    function selectIndex(idx) {
        const target = filteredItems[idx];
        if (!target) {
            return;
        }
        close();
        navigate(target.href, target);
    }

    function isOpen() {
        return !modalEl.hidden;
    }

    function open() {
        allItems = collectCommandItems(doc);
        filteredItems = allItems.slice();
        activeIndex = 0;
        lastFocusedElement = doc.activeElement;

        inputEl.value = '';
        modalEl.hidden = false;
        renderResults();
        inputEl.focus();
    }

    function close() {
        if (modalEl.hidden) {
            return;
        }
        modalEl.hidden = true;
        if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
            lastFocusedElement.focus();
        }
    }

    function toggle() {
        if (isOpen()) {
            close();
        } else {
            open();
        }
    }

    const onTriggerClick = (event) => {
        const trigger = event.target?.closest?.('[data-command-palette-trigger]');
        if (!trigger) {
            return;
        }
        event.preventDefault();
        open();
    };

    const onGlobalKeydown = (event) => {
        const key = String(event.key || '').toLowerCase();
        if ((event.ctrlKey || event.metaKey) && !event.altKey && key === 'k') {
            event.preventDefault();
            toggle();
            return;
        }

        if (!isOpen()) {
            return;
        }

        // Vietnamese IME (Telex/VNI) uses Enter/arrows to commit or pick candidates.
        if (event.isComposing || event.keyCode === 229) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (filteredItems.length > 0) {
                activeIndex = (activeIndex + 1) % filteredItems.length;
                updateActiveClasses();
                scrollActiveIntoView();
            }
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (filteredItems.length > 0) {
                activeIndex = (activeIndex - 1 + filteredItems.length) % filteredItems.length;
                updateActiveClasses();
                scrollActiveIntoView();
            }
            return;
        }

        if (event.key === 'Enter') {
            // Let a focused control (e.g. the close button) handle its own activation.
            if (event.target?.closest?.('button, a[href]')) {
                return;
            }
            event.preventDefault();
            if (filteredItems.length > 0) {
                selectIndex(activeIndex);
            }
        }
    };

    inputEl.addEventListener('input', () => {
        filteredItems = filterCommandItems(allItems, inputEl.value);
        activeIndex = 0;
        renderResults();
    });

    backdropEl.addEventListener('click', () => close());
    closeBtn.addEventListener('click', () => close());
    doc.addEventListener('click', onTriggerClick);
    doc.addEventListener('keydown', onGlobalKeydown);

    const api = {
        open,
        close,
        toggle,
        isOpen,
        destroy() {
            doc.removeEventListener('click', onTriggerClick);
            doc.removeEventListener('keydown', onGlobalKeydown);
            modalEl.remove();
            delete doc.body.dataset.ndCommandPaletteMounted;
            delete doc.__ndCommandPaletteApi;
        },
    };

    doc.body.dataset.ndCommandPaletteMounted = '1';
    doc.__ndCommandPaletteApi = api;
    return api;
}
