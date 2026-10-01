import type { Paginator } from '@/types/pagination';
import type { EditTimeMemberGroups } from '@/types/time-entries';

export type ScreencastsView = 'day' | 'week' | 'month' | 'range';

export type ScreencastsShortcut = {
    label: string;
    view: ScreencastsView;
    start: string;
    end: string;
};

export type ScreencastsTab =
    | 'all'
    | 'low_activity'
    | 'identical'
    | 'unusual_activity';

export type CaptureResource = {
    id: number;
    displayIndex: number | null;
    capturedAt: string;
    thumbnailUrl: string | null;
    keyboardActivityPercent: number | null;
    mouseActivityPercent: number | null;
    isLowActivity: boolean;
    isUnusualActivity: boolean;
    isIdentical: boolean;
};

export type CaptureGroup = {
    capturedAt: string;
    captures: CaptureResource[];
};

export type ScreencastsFilterCounts = {
    all: number;
    lowActivity: number;
    identical: number;
    unusualActivity: number;
};

export type ScreencastsPageProps = {
    members: EditTimeMemberGroups | null;
    selectedMemberId: number;
    viewingSelf: boolean;
    canDeleteForViewedMember: boolean;
    view: ScreencastsView;
    rangeStart: string;
    rangeEnd: string;
    maxRangeDays: number;
    tab: ScreencastsTab;
    filterCounts: ScreencastsFilterCounts;
    captures: Paginator<CaptureResource>;
    timezone: string;
    hasStoredTimezone: boolean;
};
