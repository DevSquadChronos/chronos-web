import { useSyncExternalStore } from 'react';

const QUERY = '(prefers-reduced-motion: reduce)';

function subscribe(onChange: () => void): () => void {
    const media = globalThis.matchMedia(QUERY);

    media.addEventListener('change', onChange);

    return () => media.removeEventListener('change', onChange);
}

/** True when the visitor asked for less motion. False on the server, so effects render their final state only after hydration. */
export function useReducedMotion(): boolean {
    return useSyncExternalStore(
        subscribe,
        () => globalThis.matchMedia(QUERY).matches,
        () => false,
    );
}
