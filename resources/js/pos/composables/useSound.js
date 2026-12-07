let sharedAudioContext = null;

function getAudioContext() {
    if (typeof window === 'undefined') {
        return null;
    }

    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (typeof AudioCtx !== 'function') {
        return null;
    }

    if (!sharedAudioContext) {
        sharedAudioContext = new AudioCtx();
    }

    return sharedAudioContext;
}

export function playBeep(options = {}) {
    const {
        frequency = 1046,
        durationMs = 85,
        type = 'sine',
        volume = 0.14,
    } = options;

    try {
        const ctx = getAudioContext();
        if (!ctx) {
            return false;
        }

        if (ctx.state === 'suspended' && typeof ctx.resume === 'function') {
            Promise.resolve(ctx.resume()).catch(() => {});
        }

        const now = ctx.currentTime || 0;
        const durationSec = Math.max(0.03, durationMs / 1000);

        const oscillator = ctx.createOscillator();
        const gainNode = ctx.createGain();

        oscillator.type = type;
        oscillator.frequency.setValueAtTime(frequency, now);

        gainNode.gain.setValueAtTime(volume, now);
        gainNode.gain.exponentialRampToValueAtTime(0.001, now + durationSec);

        oscillator.connect(gainNode);
        gainNode.connect(ctx.destination);

        oscillator.start(now);
        oscillator.stop(now + durationSec);

        return true;
    } catch (error) {
        return false;
    }
}

export function vibrateSuccess(durationMs = 100) {
    try {
        if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
            navigator.vibrate(durationMs);
            return true;
        }
    } catch (error) {
        return false;
    }
    return false;
}
