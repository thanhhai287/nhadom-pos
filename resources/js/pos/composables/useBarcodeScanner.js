import { onBeforeUnmount, onMounted } from 'vue';

const IGNORED_MODIFIER_KEYS = new Set(['Shift', 'CapsLock', 'NumLock']);

/**
 * Pure state machine detecting rapid USB HID barcode scanner bursts:
 * consecutive printable keys arriving `< maxIntervalMs` apart and ending with `Enter`.
 */
export function createUsbScannerDetector(options = {}) {
    const maxIntervalMs = Number(options.maxIntervalMs) > 0 ? Number(options.maxIntervalMs) : 50;
    const minLength = Number(options.minLength) > 0 ? Number(options.minLength) : 3;
    const onScan = typeof options.onScan === 'function' ? options.onScan : null;

    let buffer = '';
    let lastCharTimestamp = -Infinity;

    function reset() {
        buffer = '';
        lastCharTimestamp = -Infinity;
    }

    function feedKey(eventLike) {
        if (!eventLike || typeof eventLike.key !== 'string') {
            return { scanned: false, code: null };
        }

        const {
            key,
            ctrlKey = false,
            altKey = false,
            metaKey = false,
        } = eventLike;

        const now = typeof eventLike.timeStamp === 'number' && Number.isFinite(eventLike.timeStamp)
            ? eventLike.timeStamp
            : performance.now();

        if (ctrlKey || altKey || metaKey) {
            reset();
            return { scanned: false, code: null };
        }

        if (IGNORED_MODIFIER_KEYS.has(key)) {
            return { scanned: false, code: null };
        }

        if (key === 'Enter') {
            const delta = now - lastCharTimestamp;
            const candidate = buffer.trim();
            const isValidBurst = buffer.length >= minLength && delta >= 0 && delta < maxIntervalMs && candidate.length > 0;

            reset();

            if (isValidBurst) {
                if (onScan) {
                    onScan(candidate);
                }
                return { scanned: true, code: candidate };
            }

            return { scanned: false, code: null };
        }

        if (key.length === 1) {
            const delta = now - lastCharTimestamp;
            if (buffer.length > 0 && delta >= 0 && delta < maxIntervalMs) {
                buffer += key;
            } else {
                buffer = key;
            }
            lastCharTimestamp = now;
            return { scanned: false, code: null };
        }

        reset();
        return { scanned: false, code: null };
    }

    function getBuffer() {
        return buffer;
    }

    return {
        feedKey,
        reset,
        getBuffer,
    };
}

export function useUsbScanner(onScanCallback, options = {}) {
    const detector = createUsbScannerDetector({
        maxIntervalMs: options.maxIntervalMs ?? 50,
        minLength: options.minLength ?? 3,
    });

    function handleCaptureKeydown(event) {
        if (typeof options.isEnabled === 'function' && !options.isEnabled()) {
            detector.reset();
            return;
        }

        const result = detector.feedKey({
            key: event.key,
            timeStamp: typeof event.timeStamp === 'number' && event.timeStamp > 0 ? event.timeStamp : performance.now(),
            ctrlKey: event.ctrlKey,
            altKey: event.altKey,
            metaKey: event.metaKey,
        });

        if (result.scanned) {
            event.preventDefault();
            event.stopPropagation();
            onScanCallback(result.code, event);
        }
    }

    onMounted(() => {
        if (typeof window !== 'undefined') {
            window.addEventListener('keydown', handleCaptureKeydown, true);
        }
    });

    onBeforeUnmount(() => {
        if (typeof window !== 'undefined') {
            window.removeEventListener('keydown', handleCaptureKeydown, true);
        }
    });

    return {
        detector,
    };
}
