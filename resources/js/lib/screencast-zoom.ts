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
