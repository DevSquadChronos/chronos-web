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

export type SyncStatus = 'synced' | 'pending' | 'not-synced';

export type HoursByProjectSlice = {
    key: string;
    label: string;
    seconds: number;
    percentage: number;
};

export type HoursByProjectPerson = {
    id: number;
    name: string;
    avatar: string | null;
    role: string | null;
    seconds: number;
    share: number;
};

export type HoursByProjectProject = {
    id: number;
    name: string;
    seconds: number;
    share: number;
    peopleCount: number;
    sync: { status: SyncStatus; pendingSeconds: number };
    people: HoursByProjectPerson[];
};

export type HoursByProjectPersonProject = {
    id: number;
    name: string;
    seconds: number;
    share: number;
};

export type HoursByProjectPersonRow = {
    id: number;
    name: string;
    avatar: string | null;
    role: string | null;
    seconds: number;
    projectCount: number;
    mainProject: { id: number; name: string };
    projects: HoursByProjectPersonProject[];
};

export type HoursByProject = {
    totalSeconds: number;
    pendingSeconds: number;
    projectCount: number;
    peopleCount: number;
    slices: HoursByProjectSlice[];
    projects: HoursByProjectProject[];
    people: HoursByProjectPersonRow[];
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
    hoursByProject?: HoursByProject;
};
