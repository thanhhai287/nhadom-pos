import { beforeEach, describe, expect, it } from 'vitest';
import { initPasswordToggles } from '../admin/passwordToggle.js';

describe('Login & Auth Password Show/Hide Toggle (U6 — passwordToggle.js)', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('toggles password input between password and text and updates bi-eye / bi-eye-slash & aria-pressed', () => {
        document.body.innerHTML = `
            <div class="nd-password-field">
                <input id="login_password" type="password" name="password" class="form-control" value="12345678">
                <button
                    type="button"
                    class="nd-password-toggle"
                    data-password-toggle
                    data-password-target="login_password"
                    aria-label="Hiện hoặc ẩn mật khẩu"
                >
                    <i class="bi bi-eye" aria-hidden="true"></i>
                </button>
            </div>
        `;

        const count = initPasswordToggles(document);
        expect(count).toBe(1);

        const input = document.getElementById('login_password');
        const toggle = document.querySelector('[data-password-toggle]');
        const icon = toggle.querySelector('i');

        expect(input.type).toBe('password');
        expect(toggle.getAttribute('aria-pressed')).toBe('false');
        expect(icon.classList.contains('bi-eye')).toBe(true);
        expect(icon.classList.contains('bi-eye-slash')).toBe(false);

        toggle.click();
        expect(input.type).toBe('text');
        expect(toggle.getAttribute('aria-pressed')).toBe('true');
        expect(icon.classList.contains('bi-eye')).toBe(false);
        expect(icon.classList.contains('bi-eye-slash')).toBe(true);

        // Idempotent re-init must not double-bind click handler
        expect(initPasswordToggles(document)).toBe(0);

        toggle.click();
        expect(input.type).toBe('password');
        expect(toggle.getAttribute('aria-pressed')).toBe('false');
        expect(icon.classList.contains('bi-eye')).toBe(true);
    });
});
