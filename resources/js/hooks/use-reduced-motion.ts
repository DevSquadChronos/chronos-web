import { useMediaQuery } from '@/hooks/use-media-query';

/** True when the visitor asked for less motion. False on the server, so effects render their final state only after hydration. */
export function useReducedMotion(): boolean {
    return useMediaQuery('(prefers-reduced-motion: reduce)');
}
