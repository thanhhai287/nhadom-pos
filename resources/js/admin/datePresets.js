export const DATE_RANGE_FIELD_PAIRS = [
    ['start_date', 'end_date'],
    ['from_date', 'to_date'],
    ['from', 'to'],
];

/**
 * Format a Date object as local YYYY-MM-DD (never UTC toISOString, avoiding timezone day-shift).
 */
export function formatLocalDateYmd(date) {
    const d = date instanceof Date ? date : new Date(date);
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

/**
 * Build the 5 standard Vietnamese date range presets anchored to a local reference Date.
 */
export function buildDatePresets(referenceDate = new Date()) {
    const base = referenceDate instanceof Date ? referenceDate : new Date(referenceDate);
    const today = new Date(base.getFullYear(), base.getMonth(), base.getDate());
    const yesterday = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 1);
    const last7Start = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 6);
    const thisMonthStart = new Date(today.getFullYear(), today.getMonth(), 1);
    const thisMonthEnd = new Date(today.getFullYear(), today.getMonth() + 1, 0);
    const lastMonthStart = new Date(today.getFullYear(), today.getMonth() - 1, 1);
    const lastMonthEnd = new Date(today.getFullYear(), today.getMonth(), 0);

    const todayYmd = formatLocalDateYmd(today);
    const yesterdayYmd = formatLocalDateYmd(yesterday);
    const thisMonthStartYmd = formatLocalDateYmd(thisMonthStart);
    const thisMonthEndYmd = formatLocalDateYmd(thisMonthEnd);

    return [
        {
            key: 'today',
            label: 'Hôm nay',
            start: todayYmd,
            end: todayYmd,
        },
        {
            key: 'yesterday',
            label: 'Hôm qua',
            start: yesterdayYmd,
            end: yesterdayYmd,
        },
        {
            key: 'last_7_days',
            label: '7 ngày qua',
            start: formatLocalDateYmd(last7Start),
            end: todayYmd,
        },
        {
            key: 'this_month',
            label: 'Tháng này',
            start: thisMonthStartYmd,
            end: thisMonthEndYmd,
            altEnds: todayYmd !== thisMonthEndYmd ? [todayYmd] : [],
        },
        {
            key: 'last_month',
            label: 'Tháng trước',
            start: formatLocalDateYmd(lastMonthStart),
            end: formatLocalDateYmd(lastMonthEnd),
        },
    ];
}

/**
 * Resolve which preset key matches the current (startValue, endValue), or '' if custom/empty.
 */
export function resolveActiveDatePresetKey(presets, startValue, endValue) {
    const start = String(startValue || '').trim();
    const end = String(endValue || '').trim();
    if (!start || !end) {
        return '';
    }

    for (const preset of presets) {
        if (preset.start === start && preset.end === end) {
            return preset.key;
        }
    }

    for (const preset of presets) {
        if (
            preset.start === start &&
            Array.isArray(preset.altEnds) &&
            preset.altEnds.includes(end)
        ) {
            return preset.key;
        }
    }

    return '';
}

/**
 * Locate a (startInput, endInput) pair of <input type="date"> controls inside a filter form.
 */
export function findDateRangeInputs(form) {
    if (!form || typeof form.querySelector !== 'function') {
        return null;
    }

    if (
        form.getAttribute('data-date-presets') === 'off' ||
        form.hasAttribute('data-no-date-presets')
    ) {
        return null;
    }

    const explicitStart = form.querySelector('input[type="date"][data-date-range-start]');
    const explicitEnd = form.querySelector('input[type="date"][data-date-range-end]');
    if (explicitStart && explicitEnd && explicitStart !== explicitEnd) {
        return { startInput: explicitStart, endInput: explicitEnd };
    }

    for (const [startName, endName] of DATE_RANGE_FIELD_PAIRS) {
        const startInput = form.querySelector(`input[type="date"][name="${startName}"]`);
        const endInput = form.querySelector(`input[type="date"][name="${endName}"]`);
        if (startInput && endInput && startInput !== endInput) {
            return { startInput, endInput };
        }
    }

    if (form.hasAttribute('data-date-range-form')) {
        const dateInputs = Array.from(form.querySelectorAll('input[type="date"]:not([disabled])'));
        if (dateInputs.length >= 2) {
            return { startInput: dateInputs[0], endInput: dateInputs[1] };
        }
    }

    return null;
}

function dispatchInputEvents(input, win) {
    const EventCtor = win?.Event || Event;
    input.dispatchEvent(new EventCtor('input', { bubbles: true }));
    input.dispatchEvent(new EventCtor('change', { bubbles: true }));
}

function syncPresetChipsState(bar, presets, startInput, endInput) {
    const activeKey = resolveActiveDatePresetKey(presets, startInput.value, endInput.value);
    const buttons = bar.querySelectorAll('button[data-preset]');
    for (const btn of buttons) {
        const isMatch = btn.getAttribute('data-preset') === activeKey;
        btn.classList.toggle('is-active', isMatch);
        btn.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
    }
}

/**
 * Mount 1-tap Vietnamese date range preset chips onto all eligible filter forms under `root`.
 */
export function initDatePresets(
    root = typeof document !== 'undefined' ? document : null,
    { now = () => new Date() } = {}
) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return 0;
    }

    const doc = root.ownerDocument || root;
    const win = doc.defaultView || (typeof window !== 'undefined' ? window : null);
    const forms =
        typeof root.matches === 'function' && root.matches('form')
            ? [root]
            : Array.from(root.querySelectorAll('form'));

    let mountedCount = 0;

    for (const form of forms) {
        const pair = findDateRangeInputs(form);
        if (!pair) {
            continue;
        }

        const { startInput, endInput } = pair;
        const existingBar = form.querySelector('[data-nd-date-presets="1"]');
        if (existingBar) {
            syncPresetChipsState(existingBar, buildDatePresets(now()), startInput, endInput);
            continue;
        }

        const bar = doc.createElement('div');
        bar.className = 'nd-date-presets d-print-none';
        bar.setAttribute('data-nd-date-presets', '1');
        bar.setAttribute('data-testid', 'nd-date-presets');
        bar.setAttribute('role', 'group');
        bar.setAttribute('aria-label', 'Chọn nhanh khoảng ngày');

        const label = doc.createElement('span');
        label.className = 'nd-date-presets__label';
        label.innerHTML = '<i class="bi bi-calendar3" aria-hidden="true"></i><span>Chọn nhanh:</span>';
        bar.appendChild(label);

        const initialPresets = buildDatePresets(now());
        for (const preset of initialPresets) {
            const btn = doc.createElement('button');
            btn.type = 'button';
            btn.className = 'nd-date-preset-chip';
            btn.setAttribute('data-preset', preset.key);
            btn.setAttribute('data-testid', `date-preset-${preset.key}`);
            btn.setAttribute('aria-pressed', 'false');
            btn.textContent = preset.label;

            btn.addEventListener('click', () => {
                const freshPresets = buildDatePresets(now());
                const target = freshPresets.find((p) => p.key === preset.key) || preset;
                startInput.value = target.start;
                endInput.value = target.end;
                dispatchInputEvents(startInput, win);
                dispatchInputEvents(endInput, win);
                syncPresetChipsState(bar, freshPresets, startInput, endInput);

                if (form.getAttribute('data-date-presets-autosubmit') === 'true') {
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else if (typeof form.submit === 'function') {
                        form.submit();
                    }
                }
            });

            bar.appendChild(btn);
        }

        const refreshState = () => {
            syncPresetChipsState(bar, buildDatePresets(now()), startInput, endInput);
        };
        startInput.addEventListener('input', refreshState);
        startInput.addEventListener('change', refreshState);
        endInput.addEventListener('input', refreshState);
        endInput.addEventListener('change', refreshState);

        form.insertBefore(bar, form.firstChild);
        syncPresetChipsState(bar, initialPresets, startInput, endInput);
        mountedCount += 1;
    }

    if (win && win.Livewire && typeof win.Livewire.hook === 'function' && !win.__ndDatePresetsLivewireHooked) {
        win.__ndDatePresetsLivewireHooked = true;
        win.Livewire.hook('message.processed', () => {
            initDatePresets(doc, { now });
        });
    }

    return mountedCount;
}
