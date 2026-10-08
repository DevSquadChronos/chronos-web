import type { CaptureResource } from '@/types/screencasts';
import type { TimelineBand } from '@/types/time-entries';

export type UserDashboardPeriod =
    | 'today'
    | 'yesterday'
    | '7d'
    | '30d'
    | 'range';

export type UserDashboardWindow = {
    startDate: string;
    endDate: string;
    isSingleDay: boolean;
};

export type UserDashboardViewer = {
    id: number;
    name: string;
    avatar: string | null;
};

export type UserDashboardPageProps = {
    period: UserDashboardPeriod;
    window: UserDashboardWindow;
    timezone: string;
    hasStoredTimezone: boolean;
    viewer: UserDashboardViewer;
    canViewTeamDashboard: boolean;
};

export type UserDashboardSummary = {
    trackedSeconds: number;
    weekSeconds: number;
    monthSeconds: number;
    manualSeconds: number;
    idleSeconds: number;
};

export type UserDashboardTimelineBand = TimelineBand & { label: string };

export type UserDashboardTimelineDay = {
    date: string;
    startedAt: string | null;
    finishedAt: string | null;
    bands: UserDashboardTimelineBand[];
};

export type UserDashboardTimeline = {
    days: UserDashboardTimelineDay[];
};

export type UserDashboardRecentScreencasts = {
    data: CaptureResource[];
};

export type UserDashboardProjectSlice = {
    key: string;
    label: string;
    seconds: number;
    percentage: number;
};

export type UserDashboardTopProjects = {
    totalSeconds: number;
    slices: UserDashboardProjectSlice[];
};

export type UserDashboardTask = {
    key: string;
    title: string | null;
    projectId: number;
    projectName: string;
    seconds: number;
};

export type UserDashboardTopTasks = {
    tasks: UserDashboardTask[];
};

export type UserDashboardUsageItem = {
    key: string;
    kind: 'website' | 'application';
    name: string;
    seconds: number;
};
