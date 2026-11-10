import type { DashboardWindow } from '@/types/dashboard';
import type { PersonOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

export type ReportPreset =
    | 'yesterday'
    | 'this-week'
    | 'last-week'
    | 'this-month';

export type ReportPeriod = ReportPreset | 'range';

export type ReportFilters = {
    teams: string[];
    people: string[];
    projects: string[];
};

export type ReportPersonOption = PersonOption & {
    role: string | null;
};

export type ReportPersonOptionGroups = {
    active: ReportPersonOption[];
    deactivated: ReportPersonOption[];
};

export type TeamOption = {
    value: string;
    label: string;
    count: number;
};

export type ReportTabOption = {
    value: string;
    label: string;
};

export type FlaggedPeriod = {
    date: string;
    start: string;
    end: string;
    offset: string;
    activity: number;
    direction: 'below' | 'above';
};

export type DailyActivity = {
    date: string;
    activity: number;
    flagged: boolean;
};

export type BaselineRow = {
    userId: number;
    name: string;
    avatar: string | null;
    timezone: string;
    activity: number | null;
    usual: number | null;
    low: number | null;
    high: number | null;
    vsUsual: number | null;
    canViewScreencasts: boolean;
    flaggedPeriods: FlaggedPeriod[];
    days: DailyActivity[];
};

export type ReportsPageProps = {
    period: ReportPeriod;
    tab: string;
    tabs: ReportTabOption[];
    window: DashboardWindow;
    timezone: string;
    hasStoredTimezone: boolean;
    scope: 'organization' | 'projects';
    filters: ReportFilters;
    teamOptions: TeamOption[];
    projectOptions: ProjectOption[];
    personOptions: ReportPersonOptionGroups;
    hasPeople: boolean;
    baseline?: BaselineRow[];
};

export type TodayStatus = 'working' | 'paused' | 'not_started' | 'time_off';

export type TodayBand = {
    startedAt: string;
    endedAt: string;
    label: string;
};

export type TodayRow = {
    userId: number;
    name: string;
    avatar: string | null;
    timezone: string;
    date: string;
    status: TodayStatus;
    pausedSince: string | null;
    workedSeconds: number;
    startedAt: string | null;
    expectedEndAt: string | null;
    leftSeconds: number;
    bands: TodayBand[];
};
