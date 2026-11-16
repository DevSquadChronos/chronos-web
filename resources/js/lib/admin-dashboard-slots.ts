import type { DashboardScope } from '@/types/admin-dashboard';

export const DASHBOARD_SLOTS = [
    'totalTracked',
    'dailyAverage',
    'activeProjects',
    'screenshots',
    'idleTime',
    'teamMembers',
    'hoursPerDay',
    'timeByProject',
    'teamActivity',
] as const;

const WITHHELD_UNDER_SELF: readonly string[] = [
    'activeProjects',
    'teamMembers',
    'teamActivity',
];

export function dashboardSlotsFor(scope: DashboardScope): string[] {
    return scope === 'self'
        ? DASHBOARD_SLOTS.filter((slot) => !WITHHELD_UNDER_SELF.includes(slot))
        : [...DASHBOARD_SLOTS];
}
