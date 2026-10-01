// Class strings are written out in full so Tailwind can detect them. The
// col-span threshold is two columns plus the 12px grid gap, so a capture from
// two screens only spans two columns when the container is wide enough for them.
// The smallest column (200px) still fits the card footer: time, gap, both
// activity bars and the card padding.
export const ZOOM_LEVELS = [
    {
        grid: 'grid-cols-[repeat(auto-fill,minmax(200px,1fr))]',
        multiDisplaySpan: '@min-[412px]:col-span-2',
    },
    {
        grid: 'grid-cols-[repeat(auto-fill,minmax(240px,1fr))]',
        multiDisplaySpan: '@min-[492px]:col-span-2',
    },
    {
        grid: 'grid-cols-[repeat(auto-fill,minmax(320px,1fr))]',
        multiDisplaySpan: '@min-[652px]:col-span-2',
    },
    {
        grid: 'grid-cols-[repeat(auto-fill,minmax(440px,1fr))]',
        multiDisplaySpan: '@min-[892px]:col-span-2',
    },
    {
        grid: 'grid-cols-[repeat(auto-fill,minmax(600px,1fr))]',
        multiDisplaySpan: '@min-[1212px]:col-span-2',
    },
] as const;

export const DEFAULT_ZOOM_LEVEL = 0;
