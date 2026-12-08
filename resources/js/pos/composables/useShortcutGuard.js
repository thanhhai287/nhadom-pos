/**
 * Helpers deciding whether a global POS keyboard shortcut may act on a keydown event
 * without hijacking what the cashier is typing or activating.
 */

export function isEditableTarget(target) {
    if (!target || typeof target !== 'object' || typeof target.tagName !== 'string') {
        return false;
    }
    const tag = target.tagName.toUpperCase();
    if (tag === 'TEXTAREA' || tag === 'SELECT') {
        return true;
    }
    if (tag === 'INPUT') {
        const type = String(target.type || 'text').toLowerCase();
        return !['button', 'submit', 'reset', 'checkbox', 'radio', 'range', 'color', 'file', 'image'].includes(type);
    }
    return Boolean(target.isContentEditable);
}

/**
 * Elements where Enter/Space already have a native meaning (press a button, follow a link,
 * toggle a checkbox, submit a field...). A global Enter shortcut must not steal those.
 */
export function isActivationTarget(target) {
    if (!target || typeof target !== 'object' || typeof target.tagName !== 'string') {
        return false;
    }
    if (isEditableTarget(target)) {
        return true;
    }
    const tag = target.tagName.toUpperCase();
    if (tag === 'BUTTON' || tag === 'INPUT' || tag === 'SUMMARY') {
        return true;
    }
    if (tag === 'A' && typeof target.hasAttribute === 'function' && target.hasAttribute('href')) {
        return true;
    }
    const role = typeof target.getAttribute === 'function' ? target.getAttribute('role') : null;
    return ['button', 'link', 'checkbox', 'radio', 'switch', 'menuitem', 'tab', 'option'].includes(
        String(role || '')
    );
}
