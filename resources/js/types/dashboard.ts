import type { PersonOption } from '@/types/members';

export type PersonOptionGroups = {
    active: PersonOption[];
    deactivated: PersonOption[];
};

export type DashboardRange = 7 | 14 | 30;

export type DashboardFilters = {
    project: string | null;
    role: string | null;
    person: string | null;
};

export type DashboardScope = 'organization' | 'projects' | 'self';

export type TotalTrackedPayload = {
    hours: number;
    contributors?: number;
};

export type DailyAveragePayload = {
    hours: number;
};

export type ActiveProjectsPayload = {
    active: number;
    total: number;
};

export type HoursPerDayPoint = {
    date: string;
    hours: number;
};

export type HoursPerDayPayload = HoursPerDayPoint[];

export type TimeByProjectSlice = {
    key: string;
    label: string;
    hours: number;
    percentage: number;
};

export type TimeByProjectPayload = TimeByProjectSlice[];

export type ScreenshotsPayload = {
    count: number;
};

export type TimeByRoleRow = {
    slug: string;
    name: string;
    hours: number;
    share: number;
};

export type TimeByRolePayload = TimeByRoleRow[];
