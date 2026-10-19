import type { DashboardPeriod, DashboardWindow } from '@/types/dashboard';
import type { CaptureResource } from '@/types/screencasts';
import type { TimelineBand } from '@/types/time-entries';

export type UserDashboardViewer = {
    id: number;
    name: string;
    avatar: string | null;
};

export type UserDashboardPageProps = {
    period: DashboardPeriod;
    window: DashboardWindow;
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
