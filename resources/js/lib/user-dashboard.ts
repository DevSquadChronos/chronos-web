import type {
    UserDashboardPeriod,
    UserDashboardUsageItem,
} from '@/types/user-dashboard';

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

    return hours === 0 ? `${minutes}m` : `${hours}h ${minutes}m`;
}

export function formatPercent(part: number, total: number): string {
    if (total <= 0 || part <= 0) {
        return '0%';
    }

    const percent = (part / total) * 100;

    return percent < 1 ? '<1%' : `${Math.round(percent)}%`;
}

export const PERIOD_OPTIONS: readonly {
    value: UserDashboardPeriod;
    label: string;
}[] = [
    { value: 'today', label: 'Today' },
    { value: 'yesterday', label: 'Yesterday' },
    { value: '7d', label: 'Past 7 days' },
    { value: '30d', label: 'Past 30 days' },
    { value: 'range', label: 'Date range' },
];

export const SECTION_CARD_CLASSES =
    'gap-0 rounded-xl border-transparent p-6 shadow-[0_0_0_1px_rgb(15_23_42/0.02),0_1px_3px_0_rgb(15_23_42/0.05),0_1px_2px_0_rgb(15_23_42/0.05)] dark:border-slate-700 dark:shadow-none';

export const USER_DASHBOARD_SLOTS = [
    'summary',
    'timeline',
    'recentScreencasts',
    'topProjects',
    'topTasks',
] as const;

export const UNAVAILABLE_METRICS: {
    readonly meetingSeconds: number;
    readonly productiveSeconds: number;
    readonly unproductiveSeconds: number;
    readonly mobileSeconds: number;
    readonly topUsage: readonly UserDashboardUsageItem[];
    readonly topUnproductiveUsage: readonly UserDashboardUsageItem[];
} = {
    meetingSeconds: 0,
    productiveSeconds: 0,
    unproductiveSeconds: 0,
    mobileSeconds: 0,
    topUsage: [],
    topUnproductiveUsage: [],
};
