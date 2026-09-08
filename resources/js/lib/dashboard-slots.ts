import type { DashboardScope } from '@/types/dashboard';

export const DASHBOARD_SLOTS = [
    'totalTracked',
    'dailyAverage',
    'activeProjects',
    'screenshots',
    'hoursPerDay',
    'timeByProject',
    'timeByRole',
] as const;

const WITHHELD_UNDER_SELF: readonly string[] = ['activeProjects', 'timeByRole'];

export function dashboardSlotsFor(scope: DashboardScope): string[] {
    return scope === 'self'
        ? DASHBOARD_SLOTS.filter((slot) => !WITHHELD_UNDER_SELF.includes(slot))
        : [...DASHBOARD_SLOTS];
}
