/**
 * Class names for the gradient-header table used on the Edit time page, shared
 * so every table that wears that design stays in sync.
 */
export const BAND_TABLE_CARD =
    'overflow-hidden rounded-2xl border border-border bg-card';

export const BAND_THEAD =
    '[--band-end:var(--color-oxford)] [background:radial-gradient(60%_260%_at_0_0,rgb(122_52_173/0.55),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] dark:[--band-end:#0b1122]';

export const BAND_HEAD =
    'px-3 text-left text-xs font-bold tracking-[0.08em] whitespace-nowrap text-white uppercase first:pl-6 last:pr-6';

export const BAND_TBODY =
    '[&>tr:nth-child(even):not([data-adjusted])]:bg-muted/45 dark:[&>tr:nth-child(even):not([data-adjusted])]:bg-white/[0.025]';

export const BAND_ROW =
    'h-[60px] border-t border-divider text-[13px]/[18px] font-medium text-body first:border-t-0';

export const BAND_CELL =
    'px-3 py-2.5 align-middle whitespace-nowrap first:pl-6 last:pr-6';
