import type { DashboardPeriod, DashboardWindow } from '@/types/dashboard';
import type { CaptureResource } from '@/types/screencasts';
import type { TimelineBand } from '@/types/time-entries';

export type UserDashboardViewer = {
    id: number;
    name: string;
    avatar: string | null;
    role: string | null;
    projects: string[];
};

export type UserDashboardPageProps = {
    period: DashboardPeriod;
    window: DashboardWindow;
    timezone: string;
    hasStoredTimezone: boolean;
    viewer: UserDashboardViewer;
    tracker: { launchUrl: string; screencastIntervalMinutes: number | null };
};

export type UserDashboardSummary = {
    trackedSeconds: number;
    weekSeconds: number;
    dailyAverageSeconds: number;
    manualSeconds: number;
    idleSeconds: number;
    meetingSeconds: number;
};

export type UserDashboardTimelineBand = Omit<
    TimelineBand,
    'isManuallyAdjusted'
>;

export type UserDashboardTimelineDay = {
    date: string;
    startedAt: string | null;
    finishedAt: string | null;
    trackedSeconds: number;
    bands: UserDashboardTimelineBand[];
};

export type UserDashboardTimeline = {
    days: UserDashboardTimelineDay[];
};

export type UserDashboardRecentScreencasts = {
    data: CaptureResource[];
};
