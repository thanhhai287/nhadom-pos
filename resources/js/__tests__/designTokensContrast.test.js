import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT_DIR = path.resolve(__dirname, '../../..');
const TOKENS_PATH = path.join(ROOT_DIR, 'resources/sass/_tokens.scss');
const POS_SCSS_PATH = path.join(ROOT_DIR, 'resources/js/pos/pos.scss');
const STOREFRONT_SCSS_PATH = path.join(ROOT_DIR, 'resources/sass/_storefront.scss');

/**
 * Parse SCSS variables ($nd-*: value;) and :root CSS Custom Properties (--nd-*: #{$var} | value;)
 */
function parseDesignTokens(scssContent) {
    const scssVars = {};
    const scssRegex = /^\$([a-zA-Z0-9_-]+)\s*:\s*([^;]+);/gm;
    let match;
    while ((match = scssRegex.exec(scssContent)) !== null) {
        const key = match[1];
        let val = match[2].replace(/\/\/.*$/, '').trim();
        if (val.startsWith('$') && scssVars[val.slice(1)]) {
            val = scssVars[val.slice(1)];
        }
        scssVars[key] = val;
    }

    const cssVars = {};
    const rootBlockMatch = scssContent.match(/^:root\s*\{([\s\S]*?)^\}/m);
    if (rootBlockMatch) {
        const propRegex = /(--nd-[a-zA-Z0-9_-]+)\s*:\s*([^;]+);/g;
        let propMatch;
        while ((propMatch = propRegex.exec(rootBlockMatch[1])) !== null) {
            const propName = propMatch[1];
            let rawVal = propMatch[2].trim();
            const interp = rawVal.match(/^#\{\$([a-zA-Z0-9_-]+)\}$/);
            if (interp && scssVars[interp[1]]) {
                rawVal = scssVars[interp[1]];
            }
            cssVars[propName] = rawVal;
        }
        // Resolve var(--nd-*) aliases inside :root
        for (const [k, v] of Object.entries(cssVars)) {
            const alias = v.match(/^var\((--nd-[a-zA-Z0-9_-]+)\)$/);
            if (alias && cssVars[alias[1]]) {
                cssVars[k] = cssVars[alias[1]];
            }
        }
    }

    return { scssVars, cssVars };
}

/**
 * WCAG 2.1 Relative Luminance & Contrast Ratio
 */
function relativeLuminance(hex) {
    const normalized = hex.replace('#', '').trim();
    const fullHex = normalized.length === 3
        ? normalized.split('').map((ch) => ch + ch).join('')
        : normalized;

    const channels = [0, 2, 4].map((offset) => {
        const srgb = parseInt(fullHex.slice(offset, offset + 2), 16) / 255;
        return srgb <= 0.04045 ? srgb / 12.92 : Math.pow((srgb + 0.055) / 1.055, 2.4);
    });

    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

function contrastRatio(foregroundHex, backgroundHex) {
    const l1 = relativeLuminance(foregroundHex);
    const l2 = relativeLuminance(backgroundHex);
    const lighter = Math.max(l1, l2);
    const darker = Math.min(l1, l2);
    return (lighter + 0.05) / (darker + 0.05);
}

describe('Nha Dom POS Design Tokens & WCAG 2.1 AA Contrast (T33)', () => {
    const tokensContent = fs.readFileSync(TOKENS_PATH, 'utf8');
    const posScssContent = fs.readFileSync(POS_SCSS_PATH, 'utf8');
    const { cssVars } = parseDesignTokens(tokensContent);

    it('defines complete required token scales (colors, 3-tier borders, tactile shadows, spacing, typography, 44px touch height)', () => {
        expect(cssVars['--nd-primary']).toBe('#0e873f');
        expect(cssVars['--nd-bg-body']).toBe('#edf2ef');
        expect(cssVars['--nd-font-sans']).toContain('Be Vietnam Pro');
        expect(cssVars['--nd-control-height']).toBe('44px');

        // 3-tier structural border hierarchy (U1)
        expect(cssVars['--nd-border-subtle']).toBe('#d5dfe6');
        expect(cssVars['--nd-border-frame']).toBe('#b6c4d2');
        expect(cssVars['--nd-border-interactive']).toBe('#8493a5');
        expect(cssVars['--nd-border-interactive-hover']).toBe('#64748b');

        // Spacing scale: 4, 8, 12, 16, 24, 32
        expect(cssVars['--nd-space-4']).toBe('4px');
        expect(cssVars['--nd-space-8']).toBe('8px');
        expect(cssVars['--nd-space-12']).toBe('12px');
        expect(cssVars['--nd-space-16']).toBe('16px');
        expect(cssVars['--nd-space-24']).toBe('24px');
        expect(cssVars['--nd-space-32']).toBe('32px');

        // Typography scale: 14, 16, 18, 22, 28
        expect(cssVars['--nd-font-size-14']).toBe('14px');
        expect(cssVars['--nd-font-size-16']).toBe('16px');
        expect(cssVars['--nd-font-size-18']).toBe('18px');
        expect(cssVars['--nd-font-size-22']).toBe('22px');
        expect(cssVars['--nd-font-size-28']).toBe('28px');

        // Radii & Multi-layered tactile shadows
        expect(cssVars['--nd-radius-sm']).toBeTruthy();
        expect(cssVars['--nd-radius-md']).toBeTruthy();
        expect(cssVars['--nd-radius-lg']).toBeTruthy();
        expect(cssVars['--nd-shadow-sm']).toBeTruthy();
        expect(cssVars['--nd-shadow-md']).toBeTruthy();
        expect(cssVars['--nd-shadow-lg']).toBeTruthy();
        expect(cssVars['--nd-shadow-card']).toContain('inset');
        expect(cssVars['--nd-shadow-card-hover']).toContain('inset');
        expect(cssVars['--nd-shadow-btn-primary']).toContain('inset');
        expect(cssVars['--nd-shadow-btn-surface']).toContain('inset');
        expect(cssVars['--nd-focus-ring']).toBeTruthy();

        // Neutral scale 50 -> 900
        for (const step of ['50', '100', '200', '300', '400', '500', '600', '700', '800', '900']) {
            expect(cssVars[`--nd-neutral-${step}`]).toMatch(/^#[0-9a-fA-F]{6}$/);
        }
    });

    it('shares --nd-* CSS Custom Properties directly with POS screen and /shop storefront styles', () => {
        const storefrontScssContent = fs.readFileSync(STOREFRONT_SCSS_PATH, 'utf8');
        expect(posScssContent).toContain('var(--nd-primary');
        expect(posScssContent).toContain('var(--nd-control-height');
        expect(posScssContent).toContain('var(--nd-font-sans)');
        expect(posScssContent).toContain('var(--nd-radius-md');

        expect(storefrontScssContent).toContain('var(--nd-border-frame');
        expect(storefrontScssContent).toContain('var(--nd-shadow-card)');
        expect(storefrontScssContent).toContain('var(--nd-shadow-card-hover)');
        expect(storefrontScssContent).toContain('var(--nd-shadow-btn-primary)');
    });

    it('meets WCAG 2.1 AA contrast ratios (>= 4.5:1 normal text, >= 3.0:1 UI components) for all semantic pairs', () => {
        const textPairs = [
            // Primary
            { name: 'on-primary (#ffffff) on primary (#0e873f)', fg: '--nd-on-primary', bg: '--nd-primary', min: 4.5 },
            { name: 'on-primary (#ffffff) on primary-hover (#0b6e33)', fg: '--nd-on-primary', bg: '--nd-primary-hover', min: 4.5 },
            { name: 'on-primary (#ffffff) on primary-active (#085527)', fg: '--nd-on-primary', bg: '--nd-primary-active', min: 4.5 },
            { name: 'primary (#0e873f) on white surface (#ffffff)', fg: '--nd-primary', bg: '--nd-surface', min: 4.5 },
            { name: 'primary-text on primary-surface', fg: '--nd-primary-text', bg: '--nd-primary-surface', min: 4.5 },

            // Success
            { name: 'on-success on success', fg: '--nd-on-success', bg: '--nd-success', min: 4.5 },
            { name: 'success on white surface', fg: '--nd-success', bg: '--nd-surface', min: 4.5 },
            { name: 'success-text on success-surface', fg: '--nd-success-text', bg: '--nd-success-surface', min: 4.5 },

            // Warning
            { name: 'on-warning on warning', fg: '--nd-on-warning', bg: '--nd-warning', min: 4.5 },
            { name: 'warning-text on white surface', fg: '--nd-warning-text', bg: '--nd-surface', min: 4.5 },
            { name: 'warning-text on warning-surface', fg: '--nd-warning-text', bg: '--nd-warning-surface', min: 4.5 },

            // Danger
            { name: 'on-danger on danger', fg: '--nd-on-danger', bg: '--nd-danger', min: 4.5 },
            { name: 'danger on white surface', fg: '--nd-danger', bg: '--nd-surface', min: 4.5 },
            { name: 'danger-text on danger-surface', fg: '--nd-danger-text', bg: '--nd-danger-surface', min: 4.5 },

            // Info & Accent
            { name: 'on-info on info', fg: '--nd-on-info', bg: '--nd-info', min: 4.5 },
            { name: 'info on white surface', fg: '--nd-info', bg: '--nd-surface', min: 4.5 },
            { name: 'info-text on info-surface', fg: '--nd-info-text', bg: '--nd-info-surface', min: 4.5 },
            { name: 'white on accent', fg: '--nd-white', bg: '--nd-accent', min: 4.5 },
            { name: 'accent-text on accent-surface', fg: '--nd-accent-text', bg: '--nd-accent-surface', min: 4.5 },

            // Neutral & link text on tactile canvas --nd-bg-body (#edf2ef) & light surfaces
            { name: 'neutral-900 on white', fg: '--nd-neutral-900', bg: '--nd-white', min: 4.5 },
            { name: 'neutral-900 on bg-body (#edf2ef)', fg: '--nd-neutral-900', bg: '--nd-bg-body', min: 4.5 },
            { name: 'neutral-900 on neutral-50', fg: '--nd-neutral-900', bg: '--nd-neutral-50', min: 4.5 },
            { name: 'neutral-900 on neutral-100', fg: '--nd-neutral-900', bg: '--nd-neutral-100', min: 4.5 },
            { name: 'neutral-800 on white (sidebar nav text)', fg: '--nd-neutral-800', bg: '--nd-white', min: 4.5 },
            { name: 'neutral-800 on bg-body (#edf2ef)', fg: '--nd-neutral-800', bg: '--nd-bg-body', min: 4.5 },
            { name: 'neutral-800 on neutral-50', fg: '--nd-neutral-800', bg: '--nd-neutral-50', min: 4.5 },
            { name: 'neutral-700 on bg-body (#edf2ef)', fg: '--nd-neutral-700', bg: '--nd-bg-body', min: 4.5 },
            { name: 'neutral-700 on neutral-100', fg: '--nd-neutral-700', bg: '--nd-neutral-100', min: 4.5 },
            { name: 'neutral-600 on bg-body (#edf2ef)', fg: '--nd-neutral-600', bg: '--nd-bg-body', min: 4.5 },
            { name: 'neutral-600 on neutral-100', fg: '--nd-neutral-600', bg: '--nd-neutral-100', min: 4.5 },
            { name: 'neutral-500 (text-muted) on white', fg: '--nd-neutral-500', bg: '--nd-white', min: 4.5 },
            { name: 'neutral-500 (text-muted) on bg-body (#edf2ef)', fg: '--nd-neutral-500', bg: '--nd-bg-body', min: 4.5 },
            { name: 'neutral-500 (text-muted) on neutral-50', fg: '--nd-neutral-500', bg: '--nd-neutral-50', min: 4.5 },
            { name: 'neutral-500 (text-muted) on neutral-100', fg: '--nd-neutral-500', bg: '--nd-neutral-100', min: 4.5 },
            { name: 'primary-hover link on bg-body (#edf2ef)', fg: '--nd-primary-hover', bg: '--nd-bg-body', min: 4.5 },

            // Light neutral text on dark neutral surfaces
            { name: 'white on neutral-800', fg: '--nd-white', bg: '--nd-neutral-800', min: 4.5 },
            { name: 'neutral-100 on neutral-900', fg: '--nd-neutral-100', bg: '--nd-neutral-900', min: 4.5 },
            { name: 'neutral-200 on neutral-800', fg: '--nd-neutral-200', bg: '--nd-neutral-800', min: 4.5 },

            // Non-text UI boundary contrast (>= 3.0:1 WCAG 2.1 AA 1.4.11)
            { name: 'border-interactive (#8493a5) UI control boundary on white', fg: '--nd-border-interactive', bg: '--nd-white', min: 3.0 },
            { name: 'border-interactive-hover (#64748b) UI control boundary on white', fg: '--nd-border-interactive-hover', bg: '--nd-white', min: 3.0 },
            { name: 'neutral-400 UI control boundary on white', fg: '--nd-neutral-400', bg: '--nd-white', min: 3.0 },
        ];

        for (const pair of textPairs) {
            const fgHex = cssVars[pair.fg];
            const bgHex = cssVars[pair.bg];
            expect(fgHex, `Missing token ${pair.fg}`).toMatch(/^#[0-9a-fA-F]{6}$/);
            expect(bgHex, `Missing token ${pair.bg}`).toMatch(/^#[0-9a-fA-F]{6}$/);

            const ratio = contrastRatio(fgHex, bgHex);
            expect(
                ratio,
                `${pair.name} (${fgHex} vs ${bgHex}) produced ${ratio.toFixed(2)}:1, expected >= ${pair.min}:1`
            ).toBeGreaterThanOrEqual(pair.min);
        }
    });
});
