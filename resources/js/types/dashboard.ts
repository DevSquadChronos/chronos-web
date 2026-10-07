import type { PersonOption } from '@/types/members';
import type { Paginator } from '@/types/pagination';

export type PersonOptionGroups = {
    active: PersonOption[];
    deactivated: PersonOption[];
};

export type DashboardRange = 7 | 14 | 30;

export type DashboardTracker = {
    launchUrl: string;
    downloadUrl: string | null;
};

export type DashboardFilters = {
    projects: string[];
    roles: string[];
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

export type TeamMembersPayload = {
    count: number;
    online: number;
};

export type TeamActivityRow = {
    userId: number;
    name: string;
    avatar: string | null;
    role: string;
    hours: number;
};

export type TeamActivityPayload = Paginator<TeamActivityRow>;
