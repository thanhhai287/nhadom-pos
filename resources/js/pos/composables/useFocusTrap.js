import { nextTick, onBeforeUnmount, watch } from 'vue';

const FOCUSABLE_SELECTOR = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

export function getFocusableElements(container) {
    if (!container || typeof container.querySelectorAll !== 'function') {
        return [];
    }
    return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter(
        (el) => !el.hidden && el.getAttribute('aria-hidden') !== 'true' && el.tabIndex !== -1
    );
}

/**
 * Pure Tab/Shift+Tab wrap-around logic. Returns the element that should receive focus,
 * or null when the browser default is fine.
 */
export function resolveTrappedFocusTarget(container, activeElement, shiftKey) {
    const focusables = getFocusableElements(container);
    if (focusables.length === 0) {
        return container || null;
    }

    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    const isInside = Boolean(activeElement && container && container.contains(activeElement));

    if (shiftKey) {
        return !isInside || activeElement === first || activeElement === container ? last : null;
    }
    return !isInside || activeElement === last ? first : null;
}

/**
 * Keeps keyboard focus inside a modal while it is open and restores the previously focused
 * element when it closes (WCAG 2.4.3 / dialog pattern).
 */
export function useFocusTrap(containerRef, isActive) {
    let previouslyFocused = null;
    let listening = false;

    function handleKeydown(event) {
        if (event.key !== 'Tab' || !isActive()) {
            return;
        }
        const container = containerRef.value;
        if (!container) {
            return;
        }
        const target = resolveTrappedFocusTarget(container, document.activeElement, event.shiftKey);
        if (target) {
            event.preventDefault();
            target.focus();
        }
    }

    function detach() {
        if (listening && typeof document !== 'undefined') {
            document.removeEventListener('keydown', handleKeydown, true);
        }
        listening = false;
    }

    watch(
        () => Boolean(isActive()),
        async (active) => {
            if (typeof document === 'undefined') {
                return;
            }

            if (active) {
                previouslyFocused = document.activeElement;
                await nextTick();
                const container = containerRef.value;
                if (container && !container.contains(document.activeElement)) {
                    container.focus();
                }
                if (!listening) {
                    document.addEventListener('keydown', handleKeydown, true);
                    listening = true;
                }
                return;
            }

            detach();
            const toRestore = previouslyFocused;
            previouslyFocused = null;
            if (toRestore && typeof toRestore.focus === 'function' && document.contains(toRestore)) {
                toRestore.focus();
            }
        },
        { immediate: true }
    );

    onBeforeUnmount(detach);

    return { handleKeydown };
}
