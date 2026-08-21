import { useEffect, useRef, useState } from 'react';

/**
 * Tracks a local value and calls `onCommit` with it after `delay` ms of
 * inactivity. Does not fire on the initial mount.
 */
export function useDebouncedValue(
    initialValue: string,
    onCommit: (value: string) => void,
    delay = 400,
) {
    const [value, setValue] = useState(initialValue);
    const mounted = useRef(false);
    const onCommitRef = useRef(onCommit);

    useEffect(() => {
        onCommitRef.current = onCommit;
    }, [onCommit]);

    useEffect(() => {
        if (!mounted.current) {
            mounted.current = true;

            return;
        }

        const timeout = setTimeout(() => {
            onCommitRef.current(value);
        }, delay);

        return () => clearTimeout(timeout);
    }, [value, delay]);

    return [value, setValue] as const;
}
