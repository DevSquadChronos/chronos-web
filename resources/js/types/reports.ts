import type { DashboardWindow } from '@/types/dashboard';
import type { PersonOption } from '@/types/members';
import type { Paginator } from '@/types/pagination';
import type { ProjectOption } from '@/types/projects';
import type { ManualSpan } from '@/types/time-entries';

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
    estimateGroup: EstimateGroup;
    estimates: EstimatesReport | null;
    estimatesExportLimit: number;
    baseline?: BaselineRow[];
    hoursByProject?: HoursByProject;
    manualTimeSummary?: ManualTimeSummary;
    manualEditLog?: ManualEditLog;
    paidTimeOff?: PaidTimeOffReport;
    overview?: OverviewReport;
    suspiciousActivity?: SuspiciousActivityReport;
};

export type SuspiciousActivityPattern =
    | 'external_device'
    | 'suspicious_command'
    | 'artificial_activity'
    | 'git_remote_changed';

export type SuspiciousActivityCounts = Record<
    SuspiciousActivityPattern,
    number
>;

export type SuspiciousActivityPatternTotal = {
    pattern: SuspiciousActivityPattern;
    label: string;
    description: string;
    count: number;
};

export type SuspiciousActivityDay = {
    date: string;
    counts: SuspiciousActivityCounts;
};

export type SuspiciousActivityPersonRow = {
    userId: number;
    name: string;
    total: number;
    counts: SuspiciousActivityCounts;
};

export type SuspiciousActivityReport = {
    totalEvents: number;
    usersInScope: number;
    eventsPerUser: number | null;
    patterns: SuspiciousActivityPatternTotal[];
    days: SuspiciousActivityDay[];
    people: SuspiciousActivityPersonRow[];
};

export type EstimateGroup = 'sprint' | 'epic' | 'task';

export type EstimateAccuracy = 'on_plan' | 'over' | 'under';

export type EstimateRow = {
    key: string;
    label: string;
    taskKey: string | null;
    project: { id: number; name: string } | null;
    taskCount: number;
    points: number;
    estimatedSeconds: number;
    trackedSeconds: number;
    differenceSeconds: number;
    deviation: number;
    accuracy: EstimateAccuracy;
};

export type EstimatesTotal = {
    taskCount: number;
    points: number;
    estimatedSeconds: number;
    trackedSeconds: number;
    differenceSeconds: number;
    percentOfEstimate: number;
};

export type EstimatesReport = {
    group: EstimateGroup;
    rows: EstimateRow[];
    total: EstimatesTotal;
    unpointedCount: number;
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
    ptoSeconds: number;
    state: OverviewDayState;
};

export type OverviewPerson = {
    id: number;
    name: string;
    avatar: string | null;
    role: string | null;
    trackedSeconds: number;
    idleSeconds: number;
    meetingSeconds: number;
    manualSeconds: number;
    idlePercent: number;
    meetingPercent: number;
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
        meetingSeconds: number;
        manualSeconds: number;
        idlePercent: number;
        meetingPercent: number;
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
    isPto: boolean;
    manualSpans: ManualSpan[];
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

export type PaidTimeOffPeriod = {
    from: string;
    to: string;
    requests: number;
    seconds: number;
};

export type PaidTimeOffRow = {
    userId: number;
    name: string;
    requests: number;
    seconds: number;
    periods: PaidTimeOffPeriod[];
};

export type PaidTimeOffReport = {
    rows: PaidTimeOffRow[];
    totals: {
        seconds: number;
        requests: number;
        people: number;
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

export type UnproductiveUsageItem = {
    key: string;
    kind: 'website' | 'application';
    name: string;
    seconds: number;
};

export type MeetingTimeRow = {
    userId: number;
    name: string;
    avatar: string | null;
    meetingSeconds: number;
    trackedSeconds: number;
    sharePercent: number | null;
};

export type AppsMeetingsReport = {
    peopleCount: number;
    usage: {
        available: boolean;
        items: UnproductiveUsageItem[];
    };
    meetings: {
        rows: MeetingTimeRow[];
        total: {
            meetingSeconds: number;
            trackedSeconds: number;
            sharePercent: number | null;
        };
    };
};

export type AppsMeetingsProps = {
    appsMeetings?: AppsMeetingsReport;
};
