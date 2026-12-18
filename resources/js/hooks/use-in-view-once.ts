import { useCallback, useEffect, useState } from 'react';

/**
 * Becomes true the first time the element is at least `threshold` visible and stays true.
 * Attach the returned callback as the element's `ref`.
 */
export function useInViewOnce<T extends Element>(
    threshold = 0.3,
): readonly [(node: T | null) => void, boolean] {
    const [node, setNode] = useState<T | null>(null);
    const [seen, setSeen] = useState(false);
    const ref = useCallback((element: T | null) => setNode(element), []);

    useEffect(() => {
        if (!node || seen) {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    setSeen(true);
                    observer.disconnect();
                }
            },
            { threshold },
        );

        observer.observe(node);

        return () => observer.disconnect();
    }, [node, seen, threshold]);

    return [ref, seen] as const;
}
