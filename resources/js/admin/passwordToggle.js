/**
 * Resolve the password <input> associated with a `[data-password-toggle]` button.
 */
export function findPasswordInputForToggle(button, doc = null) {
    if (!button) {
        return null;
    }

    const ownerDoc = doc || button.ownerDocument || (typeof document !== 'undefined' ? document : null);
    const targetId =
        button.getAttribute('data-password-target') ||
        button.getAttribute('aria-controls') ||
        '';

    if (targetId && ownerDoc && typeof ownerDoc.getElementById === 'function') {
        const byId = ownerDoc.getElementById(targetId);
        if (byId) {
            return byId;
        }
    }

    const group =
        typeof button.closest === 'function'
            ? button.closest('.nd-password-field, .input-group, .form-group')
            : null;

    if (group && typeof group.querySelector === 'function') {
        return group.querySelector('input[data-password-input], input[type="password"], input[type="text"]');
    }

    return null;
}

/**
 * Bind accessible password visibility toggle buttons (`[data-password-toggle]`).
 * Swaps `<input type="password"|"text">`, updates `aria-pressed`, and toggles `bi-eye` / `bi-eye-slash`.
 */
export function initPasswordToggles(root = typeof document !== 'undefined' ? document : null) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return 0;
    }

    const doc = root.ownerDocument || root;
    const buttons =
        typeof root.matches === 'function' && root.matches('[data-password-toggle]')
            ? [root]
            : Array.from(root.querySelectorAll('[data-password-toggle]'));

    let boundCount = 0;

    for (const button of buttons) {
        if (button.getAttribute('data-password-toggle-ready') === '1') {
            continue;
        }

        const input = findPasswordInputForToggle(button, doc);
        if (!input) {
            continue;
        }

        button.setAttribute('data-password-toggle-ready', '1');
        input.setAttribute('data-password-input', '1');

        const syncToggleVisual = () => {
            const isRevealed = input.type === 'text';
            button.setAttribute('aria-pressed', isRevealed ? 'true' : 'false');
            const icon = button.querySelector('i');
            if (icon) {
                icon.classList.toggle('bi-eye', !isRevealed);
                icon.classList.toggle('bi-eye-slash', isRevealed);
            }
        };

        syncToggleVisual();

        button.addEventListener('click', (event) => {
            event.preventDefault();
            input.type = input.type === 'password' ? 'text' : 'password';
            syncToggleVisual();
        });

        boundCount += 1;
    }

    return boundCount;
}
