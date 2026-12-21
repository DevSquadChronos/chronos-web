import {
    DEFAULT_LOCALE_TAG,
    formatDuration,
    formatNumber,
    withPlainSpaces,
} from '@/lib/format';
import type {
    DashboardPeriod,
    DashboardUsageItem,
    DashboardWindow,
} from '@/types/dashboard';

export function formatDashboardDuration(
    seconds: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return formatDuration(seconds, locale, 'dashboard');
}

export function formatHoursMinutes(
    seconds: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return formatDuration(seconds, locale, 'full');
}

/** Hours with one fixed decimal in the active language, e.g. "5.0h" or "3,5h". */
export function formatHoursDecimal(
    hours: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return `${formatNumber(hours, locale, { minimumFractionDigits: 1, maximumFractionDigits: 1 })}h`;
}

/** Whole hours, or one decimal when needed, in the active language. */
export function formatHoursShort(
    hours: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return `${formatNumber(hours, locale, { maximumFractionDigits: 1 })}h`;
}

export function formatPercent(part: number, total: number): string {
    if (total <= 0 || part <= 0) {
        return '0%';
    }

    const percent = (part / total) * 100;

    return percent < 1 ? '<1%' : `${Math.round(percent)}%`;
}

export type PeriodOption = {
    readonly value: DashboardPeriod;
    readonly labelKey: string;
};

export const PERIOD_OPTIONS: readonly PeriodOption[] = [
    { value: 'today', labelKey: 'Today' },
    { value: 'yesterday', labelKey: 'Yesterday' },
    { value: '7d', labelKey: 'Past 7 days' },
    { value: '30d', labelKey: 'Past 30 days' },
    { value: 'range', labelKey: 'Date range' },
];

export const COMPANY_PERIOD_OPTIONS: readonly PeriodOption[] = [
    { value: 'today', labelKey: 'Today' },
    { value: 'week', labelKey: 'This week' },
    { value: 'month', labelKey: 'This month' },
    { value: '30d', labelKey: 'Last 30 days' },
    { value: 'range', labelKey: 'Custom range' },
];

export function dashboardPeriodQuery(
    period: DashboardPeriod,
    window: Readonly<DashboardWindow>,
): Record<string, string> {
    return period === 'range'
        ? { period, start: window.startDate, end: window.endDate }
        : { period };
}

function utcDay(date: string): Date {
    return new Date(`${date}T00:00:00Z`);
}

export function formatPeriodLabel(
    period: DashboardPeriod,
    window: Readonly<DashboardWindow>,
    labels: Readonly<{ today: string; yesterday: string }>,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    const monthDay = new Intl.DateTimeFormat(locale, {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });

    if (period === 'today' || period === 'yesterday') {
        return `${period === 'today' ? labels.today : labels.yesterday} · ${monthDay.format(utcDay(window.endDate))}`;
    }

    if (window.isSingleDay) {
        return monthDay.format(utcDay(window.endDate));
    }

    return withPlainSpaces(
        monthDay.formatRange(utcDay(window.startDate), utcDay(window.endDate)),
    );
}

/** Short "Jan 5 – 11" style span for local-midnight dates in the active language. */
export function formatDateSpan(
    start: Date,
    end: Date,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    const monthDay = new Intl.DateTimeFormat(locale, {
        month: 'short',
        day: 'numeric',
    });

    return start.getTime() === end.getTime()
        ? monthDay.format(start)
        : monthDay.formatRange(start, end);
}

export function screencastsPeriodQuery(
    window: Readonly<DashboardWindow>,
): Record<string, string> {
    return window.isSingleDay
        ? { view: 'day', date: window.startDate }
        : {
              view: 'range',
              range_start: window.startDate,
              range_end: window.endDate,
          };
}

/**
 * The Reports period query for a dashboard window. Reports and the dashboard use different period
 * enums, so the exact window is forwarded as a date range (both cap it at 45 days) to land on the
 * same dates the signal was measured over.
 */
export function reportsPeriodQuery(
    window: Readonly<DashboardWindow>,
): Record<string, string> {
    return {
        period: 'range',
        start: window.startDate,
        end: window.endDate,
    };
}

export const SEGMENTED_LIST_CLASSES =
    'h-[42px]! gap-0.5 overflow-y-hidden rounded-2xl border border-input bg-card p-1 dark:border-input dark:bg-card';

export const SEGMENTED_TRIGGER_CLASSES =
    'h-8 flex-none rounded-lg px-3.5 py-0 text-[13px]/[18px] font-medium text-muted-foreground hover:bg-transparent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:text-muted-foreground dark:hover:text-foreground data-[state=active]:bg-segment data-[state=active]:font-semibold data-[state=active]:text-white data-[state=active]:hover:text-white dark:data-[state=active]:bg-segment dark:data-[state=active]:text-white dark:data-[state=active]:hover:text-white aria-selected:bg-segment aria-selected:font-semibold aria-selected:text-white aria-selected:hover:text-white dark:aria-selected:bg-segment dark:aria-selected:text-white dark:aria-selected:hover:text-white';

export const SECTION_CARD_CLASSES =
    'gap-0 rounded-2xl border border-border bg-card p-6 shadow-none';

export const FEATURED_SURFACE_CLASSES =
    'border border-transparent [--featured-surface:var(--color-oxford)] [background:linear-gradient(180deg,rgb(255_255_255/0.06),transparent_40%)_padding-box,linear-gradient(var(--featured-surface),var(--featured-surface))_padding-box,linear-gradient(135deg,rgb(255_255_255/0.3),#8b6cff_55%,var(--color-electric))_border-box] dark:[--featured-surface:#0b1122]';

export const TABLE_HEAD_BAND_CLASSES =
    '[--band-end:var(--color-oxford)] [--band-glow:rgb(122_52_173/0.55)] [background:radial-gradient(60%_260%_at_0_0,var(--band-glow),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] dark:[--band-end:#0b1122] dark:[--band-glow:rgb(122_52_173/0.45)]';

export const STATUS_TONE_CLASSES = {
    warning: 'bg-[#fbf1dc] text-warning dark:bg-warning/14',
    info: 'bg-[#e8edf8] text-[#2f4a8a] dark:bg-[#9fb4e8]/14 dark:text-[#9fb4e8]',
    danger: 'bg-[#fbe9e7] text-destructive dark:bg-destructive/14',
} as const;

export const AVATAR_INITIALS_CLASSES =
    'bg-accent font-bold tracking-[0.02em] text-tekhelet dark:bg-accent dark:text-thistle';

export const UNAVAILABLE_METRICS: {
    readonly productiveSeconds: number;
    readonly unproductiveSeconds: number;
    readonly mobileSeconds: number;
    readonly topUsage: readonly DashboardUsageItem[];
    readonly topUnproductiveUsage: readonly DashboardUsageItem[];
    readonly topUnratedUsage: readonly DashboardUsageItem[];
} = {
    productiveSeconds: 0,
    unproductiveSeconds: 0,
    mobileSeconds: 0,
    topUsage: [],
    topUnproductiveUsage: [],
    topUnratedUsage: [],
};
