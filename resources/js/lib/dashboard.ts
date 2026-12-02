import type {
    DashboardPeriod,
    DashboardUsageItem,
    DashboardWindow,
} from '@/types/dashboard';

export function formatDashboardDuration(seconds: number): string {
    const safe = Math.max(0, Math.round(seconds));

    if (safe === 0) {
        return '0m';
    }

    if (safe < 60) {
        return '<1m';
    }

    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);

    return hours === 0
        ? `${minutes}m`
        : `${hours}h ${String(minutes).padStart(2, '0')}m`;
}

export function formatHoursMinutes(seconds: number): string {
    const safe = Math.max(0, Math.round(seconds));

    return `${Math.floor(safe / 3600)}h ${String(Math.floor((safe % 3600) / 60)).padStart(2, '0')}m`;
}

export function formatPercent(part: number, total: number): string {
    if (total <= 0 || part <= 0) {
        return '0%';
    }

    const percent = (part / total) * 100;

    return percent < 1 ? '<1%' : `${Math.round(percent)}%`;
}

export const PERIOD_OPTIONS: readonly {
    value: DashboardPeriod;
    label: string;
}[] = [
    { value: 'today', label: 'Today' },
    { value: 'yesterday', label: 'Yesterday' },
    { value: '7d', label: 'Past 7 days' },
    { value: '30d', label: 'Past 30 days' },
    { value: 'range', label: 'Date range' },
];

export const COMPANY_PERIOD_OPTIONS: readonly {
    value: DashboardPeriod;
    label: string;
}[] = [
    { value: 'today', label: 'Today' },
    { value: 'week', label: 'This week' },
    { value: 'month', label: 'This month' },
    { value: '30d', label: 'Last 30 days' },
    { value: 'range', label: 'Custom range' },
];

export function dashboardPeriodQuery(
    period: DashboardPeriod,
    window: Readonly<DashboardWindow>,
): Record<string, string> {
    return period === 'range'
        ? { period, start: window.startDate, end: window.endDate }
        : { period };
}

const MONTH_DAY = new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    timeZone: 'UTC',
});

function monthDayParts(date: string): { month: string; day: string } {
    const parts = MONTH_DAY.formatToParts(new Date(`${date}T00:00:00Z`));

    return {
        month: parts.find((part) => part.type === 'month')?.value ?? '',
        day: parts.find((part) => part.type === 'day')?.value ?? '',
    };
}

export function formatPeriodLabel(
    period: DashboardPeriod,
    window: Readonly<DashboardWindow>,
): string {
    const start = monthDayParts(window.startDate);
    const end = monthDayParts(window.endDate);

    if (period === 'today' || period === 'yesterday') {
        return `${period === 'today' ? 'Today' : 'Yesterday'} · ${end.month} ${end.day}`;
    }

    if (window.isSingleDay) {
        return `${end.month} ${end.day}`;
    }

    return start.month === end.month
        ? `${start.month} ${start.day} – ${end.day}`
        : `${start.month} ${start.day} – ${end.month} ${end.day}`;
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
