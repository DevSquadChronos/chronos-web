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
    keyboardActivityPercent: number | null;
    mouseActivityPercent: number | null;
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
