import type { Paginator } from '@/types/pagination';
import type { EditTimeMemberGroups } from '@/types/time-entries';

export type ScreencastsView = 'day' | 'week' | 'month' | 'range';

export type ScreencastsShortcut = {
    label: string;
    view: ScreencastsView;
    start: string;
    end: string;
};

export type ScreencastsTab = 'all' | 'low_activity';

export type CaptureResource = {
    id: number;
    displayIndex: number | null;
    capturedAt: string;
    thumbnailUrl: string | null;
    imageUrl: string | null;
    keyboardActivityPercent: number | null;
    mouseActivityPercent: number | null;
    durationSeconds: number;
    timeEntryId: number;
    timeEntryTrackedSeconds: number;
    timeEntryRunning: boolean;
    timeEntryInPeriod: boolean;
    keystrokes: number | null;
    mouseMovements: number | null;
};

export type ActivityPeak = {
    keystrokes: number | null;
    mouseMovements: number | null;
};

export type ScreencastsDeletedFlash = {
    ids: number[];
    count: number;
    seconds: number;
};

export type CaptureGroup = {
    capturedAt: string;
    captures: CaptureResource[];
};

export type ScreencastsFilterCounts = {
    all: number;
    lowActivity: number;
};

export type ScreencastsPageProps = {
    members: EditTimeMemberGroups | null;
    memberName: string;
    trackedSeconds: number;
    activityPeaks: Record<string, ActivityPeak>;
    selectedMemberId: number;
    viewerId: number;
    viewingSelf: boolean;
    canDeleteForViewedMember: boolean;
    view: ScreencastsView;
    rangeStart: string;
    rangeEnd: string;
    timeWindow: { from: string; to: string; offset?: string } | null;
    maxRangeDays: number;
    tab: ScreencastsTab;
    filterCounts: ScreencastsFilterCounts;
    captures: Paginator<CaptureResource>;
    timezone: string;
    hasStoredTimezone: boolean;
};
