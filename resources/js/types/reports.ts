import type { DashboardWindow } from '@/types/dashboard';
import type { PersonOption } from '@/types/members';
import type { Paginator } from '@/types/pagination';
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
    manualTimeSummary?: ManualTimeSummary;
    manualEditLog?: ManualEditLog;
    overview?: OverviewReport;
};

export type ReportFlag =
    | 'below-expected'
    | 'above-expected'
    | 'low-activity'
    | 'high-manual';

export type OverviewDayState =
    | 'expected'
    | 'over'
    | 'short'
    | 'missing'
    | 'weekend-off'
    | 'pto'
    | 'in-progress';

export type OverviewDay = {
    date: string;
    isWeekend: boolean;
};

export type OverviewPersonDay = {
    seconds: number;
    state: OverviewDayState;
};

export type OverviewPerson = {
    id: number;
    name: string;
    avatar: string | null;
    role: string | null;
    trackedSeconds: number;
    idleSeconds: number;
    manualSeconds: number;
    idlePercent: number;
    manualPercent: number;
    activityPercent: number | null;
    expectedSeconds: number;
    flags: ReportFlag[];
    days: OverviewPersonDay[];
};

export type OverviewReport = {
    days: OverviewDay[];
    people: OverviewPerson[];
    totals: {
        trackedSeconds: number;
        idleSeconds: number;
        manualSeconds: number;
        idlePercent: number;
        manualPercent: number;
        activityPercent: number | null;
        belowCount: number;
        aboveCount: number;
        flaggedCount: number;
    };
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

export type ManualTimeRow = {
    userId: number;
    name: string;
    manualSeconds: number;
    trackedSeconds: number;
    share: number;
    isHighManual: boolean;
    edits: number;
};

export type ManualTimeSummary = {
    rows: ManualTimeRow[];
    totals: {
        manualSeconds: number;
        trackedSeconds: number;
        share: number | null;
        isHighManual: boolean;
        edits: number;
    };
};

export type ManualEditInterval = {
    startedAt: string;
    endedAt: string | null;
};

export type ManualEditType = 'added' | 'edited' | 'deleted';

export type ManualEditLogEntry = {
    id: number;
    day: string;
    person: string;
    changedAt: string;
    type: ManualEditType;
    before: ManualEditInterval | null;
    after: ManualEditInterval | null;
    differenceSeconds: number;
    changedBy: string;
    reason: string;
};

export type ManualEditLog = Paginator<ManualEditLogEntry>;
