import { useFormat } from '@/lib/format';

/** Formats seconds like the desktop menu bar: `mm:ss`, or `h:mm:ss` from an hour on. */
export function useElapsedLabel(): (seconds: number) => string {
    const format = useFormat();

    return (seconds: number) => {
        const safe = Math.max(0, Math.floor(seconds));
        const hours = Math.floor(safe / 3600);
        const pad = (value: number) =>
            format.number(value, { minimumIntegerDigits: 2 });
        const rest = `${pad(Math.floor((safe % 3600) / 60))}:${pad(safe % 60)}`;

        return hours > 0 ? `${format.number(hours)}:${rest}` : rest;
    };
}
