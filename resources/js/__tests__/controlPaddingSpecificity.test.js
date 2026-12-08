import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT_DIR = path.resolve(__dirname, '../../..');
const APP_SCSS = fs.readFileSync(path.join(ROOT_DIR, 'resources/sass/app.scss'), 'utf8');

/**
 * Regression: the global control-sizing rule used `.form-control:not(.form-control-sm):not(textarea)`,
 * whose specificity (0,2,1) beat component rules such as `.form-control.nd-auth-input` (0,2,0).
 * The login/reset inputs lost their icon padding (icon drawn over the placeholder/typed text) and
 * the password field lost the room reserved for the show/hide button.
 */
describe('global form control sizing does not override component padding', () => {
    it('keeps the base .form-control / .custom-select sizing at single-class specificity', () => {
        expect(APP_SCSS).toContain('.form-control:where(:not(.form-control-sm):not(textarea))');
        expect(APP_SCSS).toContain('.custom-select:where(:not(.custom-select-sm))');
        expect(APP_SCSS).not.toMatch(/\.form-control:not\(/);
        expect(APP_SCSS).not.toMatch(/\.custom-select:not\(/);
    });

    it('does not force padding-right on .custom-select (room for the dropdown arrow)', () => {
        const block = APP_SCSS.match(/\.custom-select:where\(:not\(\.custom-select-sm\)\)\s*\{([^}]*)\}/);
        expect(block).not.toBeNull();
        expect(block[1]).not.toMatch(/padding\s*:/);
        expect(block[1]).not.toMatch(/padding-right/);
    });

    it('auth icon inputs reserve space for the leading icon and the password toggle', () => {
        const input = APP_SCSS.match(/\.form-control\.nd-auth-input\s*\{([^}]*)\}/);
        expect(input).not.toBeNull();
        expect(input[1]).toMatch(/padding-left:\s*2\.55rem/);
        const password = APP_SCSS.match(/\.form-control\.nd-auth-input--password\s*\{([^}]*)\}/);
        expect(password).not.toBeNull();
        expect(password[1]).toMatch(/padding-right:\s*3\.05rem/);
    });
});
