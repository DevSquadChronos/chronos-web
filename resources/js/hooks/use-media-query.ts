import { useSyncExternalStore } from 'react';

type MediaQueryStore = {
    list: MediaQueryList;
    subscribe: (onChange: () => void) => () => void;
    getSnapshot: () => boolean;
};

const stores = new Map<string, MediaQueryStore>();

/** One `MediaQueryList` and one stable subscribe function per query, shared by every caller. */
function storeFor(query: string): MediaQueryStore {
    let store = stores.get(query);

    if (!store) {
        const list = globalThis.matchMedia(query);

        store = {
            list,
            subscribe: (onChange) => {
                list.addEventListener('change', onChange);

                return () => list.removeEventListener('change', onChange);
            },
            getSnapshot: () => list.matches,
        };
        stores.set(query, store);
    }

    return store;
}

const subscribeOnServer = () => () => {};

const serverSnapshot = () => false;

/** True while the media query matches. False on the server and during hydration. */
export function useMediaQuery(query: string): boolean {
    const isServer = typeof globalThis.window === 'undefined';
    const store = isServer ? null : storeFor(query);

    return useSyncExternalStore(
        store?.subscribe ?? subscribeOnServer,
        store?.getSnapshot ?? serverSnapshot,
        serverSnapshot,
    );
}
