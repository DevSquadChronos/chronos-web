import type { PersonOption } from '@/types/members';

export type PersonOptionGroups = {
    active: PersonOption[];
    deactivated: PersonOption[];
};

export type DashboardFilters = {
    project: string | null;
    role: string | null;
    person: string | null;
};

export type DashboardScope = 'organization' | 'projects' | 'self';

export type TotalTrackedPayload = {
    hours: number;
    contributors: number;
};

export type DailyAveragePayload = {
    hours: number;
};
