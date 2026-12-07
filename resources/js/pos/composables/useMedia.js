import { ref, watchEffect } from 'vue';

export function useMedia(query, fallback = false) {
    const matches = ref(fallback);

    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
        return matches;
    }

    watchEffect((onCleanup) => {
        const media = window.matchMedia(query);
        matches.value = Boolean(media.matches);

        const onChange = (event) => {
            matches.value = Boolean(event ? event.matches : media.matches);
        };

        if (typeof media.addEventListener === 'function') {
            media.addEventListener('change', onChange);
            onCleanup(() => media.removeEventListener('change', onChange));
        } else if (typeof media.addListener === 'function') {
            media.addListener(onChange);
            onCleanup(() => media.removeListener(onChange));
        }
    });

    return matches;
}
