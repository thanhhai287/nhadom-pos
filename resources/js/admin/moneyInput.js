/**
 * Vietnamese VND Smart Money Input (`[data-money-input]`) — T34
 *
 * - Formats integer VND digits with thousand dots (`1250000` -> `1.250.000`) as the user types.
 * - Preserves logical cursor position across thousand-dot insertions/removals.
 * - Automatically strips thousand separators back to clean integer digits (`1250000`)
 *   before form submission so Laravel FormRequests receive exact numeric values.
 */

export function stripVndInputDigits(rawValue, allowNegative = false) {
    if (rawValue === null || rawValue === undefined) {
        return '';
    }
    let str = String(rawValue).trim();
    if (str === '') {
        return '';
    }

    const isNegative = allowNegative && str.startsWith('-');

    // Handle initial float strings from Blade accessors like "25000.00" when no thousand dots exist
    if (/^-?\d+\.\d{1,2}$/.test(str)) {
        str = String(Math.round(parseFloat(str)));
    }

    const digitsOnly = str.replace(/\D+/g, '');
    if (digitsOnly === '') {
        return '';
    }

    // Normalize leading zeros ("00500" -> "500", "0" -> "0")
    const normalized = digitsOnly.replace(/^0+(?=\d)/, '');
    return isNegative && normalized !== '0' ? `-${normalized}` : normalized;
}

export function formatVndInputDigits(rawValue, allowNegative = false) {
    const clean = stripVndInputDigits(rawValue, allowNegative);
    if (clean === '') {
        return '';
    }

    const isNegative = clean.startsWith('-');
    const unsigned = isNegative ? clean.slice(1) : clean;
    const withDots = unsigned.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return isNegative ? `-${withDots}` : withDots;
}

export function formatMoneyInputElement(input) {
    if (!input || typeof input.value !== 'string') {
        return;
    }

    const allowNegative = input.hasAttribute('data-allow-negative');
    const prevValue = input.value;
    const selectionStart = typeof input.selectionStart === 'number' ? input.selectionStart : prevValue.length;

    // Count how many digits appeared before cursor in previous value
    const digitsBeforeCursor = prevValue.slice(0, selectionStart).replace(/\D+/g, '').length;
    const formatted = formatVndInputDigits(prevValue, allowNegative);

    if (formatted === prevValue) {
        return;
    }

    input.value = formatted;

    if (typeof input.setSelectionRange === 'function' && document.activeElement === input) {
        let seenDigits = 0;
        let nextCursor = formatted.length;
        if (digitsBeforeCursor === 0) {
            nextCursor = formatted.startsWith('-') ? 1 : 0;
        } else {
            for (let i = 0; i < formatted.length; i += 1) {
                if (/\d/.test(formatted[i])) {
                    seenDigits += 1;
                    if (seenDigits === digitsBeforeCursor) {
                        nextCursor = i + 1;
                        break;
                    }
                }
            }
        }
        try {
            input.setSelectionRange(nextCursor, nextCursor);
        } catch (_) {
            // Ignore inputs that do not support selection ranges
        }
    }
}

export function setMoneyInputValue(input, numericOrStringValue) {
    if (!input) {
        return;
    }
    const allowNegative = input.hasAttribute('data-allow-negative');
    input.value = formatVndInputDigits(numericOrStringValue, allowNegative);
}

export function unmaskFormMoneyInputs(form) {
    if (!form || typeof form.querySelectorAll !== 'function') {
        return;
    }
    const inputs = form.querySelectorAll('input[data-money-input]');
    inputs.forEach((input) => {
        const allowNegative = input.hasAttribute('data-allow-negative');
        input.value = stripVndInputDigits(input.value, allowNegative);
    });
}

export function initMoneyInputs(root = document) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return;
    }

    root.querySelectorAll('input[data-money-input]').forEach((input) => {
        if (!input.getAttribute('inputmode')) {
            input.setAttribute('inputmode', 'numeric');
        }
        if (input.value !== '') {
            input.value = formatVndInputDigits(input.value, input.hasAttribute('data-allow-negative'));
        }
    });

    if (root === document && !document.__ndMoneyInputBound) {
        document.__ndMoneyInputBound = true;

        document.addEventListener('input', (event) => {
            const target = event.target;
            if (target && target.matches && target.matches('input[data-money-input]')) {
                formatMoneyInputElement(target);
            }
        });

        // Capture phase ensures inputs are unmasked before native submit or jQuery submit handlers
        document.addEventListener(
            'submit',
            (event) => {
                const form = event.target;
                if (form && form.tagName === 'FORM') {
                    unmaskFormMoneyInputs(form);
                }
            },
            true
        );
    }
}
