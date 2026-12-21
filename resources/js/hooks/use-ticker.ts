import { useEffect, useRef, useState } from 'react';
import { useIsClient } from '@/hooks/use-is-client';

/**
 * Calls `callback` every `intervalMs` while `enabled` and the tab is visible.
 * The interval is cleared on unmount and while the tab is hidden.
 */
export function useTicker(
    callback: () => void,
    intervalMs: number,
    enabled = true,
): void {
    const saved = useRef(callback);

    useEffect(() => {
        saved.current = callback;
    }, [callback]);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        let timer: ReturnType<typeof setInterval> | undefined;

        const start = () => {
            if (timer === undefined) {
                timer = setInterval(() => saved.current(), intervalMs);
            }
        };

        const stop = () => {
            clearInterval(timer);
            timer = undefined;
        };

        const onVisibility = () => (document.hidden ? stop() : start());

        if (!document.hidden) {
            start();
        }

        document.addEventListener('visibilitychange', onVisibility);

        return () => {
            stop();
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, [intervalMs, enabled]);
}

/**
 * The current time in milliseconds, refreshed every `intervalMs`. Null on the server and during
 * hydration, so clocks render a placeholder there instead of a value that would not match.
 */
export function useNow(intervalMs = 1000): number | null {
    const isClient = useIsClient();
    const [now, setNow] = useState(() => Date.now());

    useTicker(() => setNow(Date.now()), intervalMs);

    return isClient ? now : null;
}
