import type { Paginator } from '@/types/pagination';

export type TimeEntryTask = {
    id: number;
    title: string;
    isAdHoc: boolean;
    jiraKey: string | null;
};

export type TimeEntryProject = {
    id: number;
    name: string;
};

export type TimeEntrySource = 'tracked' | 'manual' | 'pto';

export type TimeEntryRow = {
    id: number;
    startedAt: string;
    endedAt: string | null;
    trackedSeconds: number;
    source: TimeEntrySource;
    project: TimeEntryProject | null;
    task: TimeEntryTask | null;
    reason: string | null;
    changedBy: { id: number; name: string } | null;
    isManuallyAdjusted: boolean;
    isRunning: boolean;
    version: string;
};

export type EditTimeTaskOption = {
    id: number;
    title: string;
    jiraKey: string | null;
};

export type EditTimeProjectOption = {
    id: number;
    name: string;
    tasks: EditTimeTaskOption[];
};

export type NotWorkingRow = {
    startedAt: string;
    endedAt: string;
    seconds: number;
};

export type ManualSpan = {
    startedAt: string;
    endedAt: string;
};

export type TimelineBand = {
    id: number;
    startedAt: string;
    endedAt: string | null;
    isManuallyAdjusted: boolean;
    manualSpans: ManualSpan[];
    isPto: boolean;
    label: string;
};

/** An Edit Time band; `countsTime` is false for a finished entry whose counted time is gone, which the bar leaves out. */
export type EditTimeTimelineBand = TimelineBand & { countsTime: boolean };

export type CarriedOverRow = {
    id: number;
    startedAt: string;
    endedAt: string;
    label: string;
    isPto: boolean;
    previousDate: string;
};

export type EditTimeSummary = {
    trackedSeconds: number;
    startedAt: string | null;
    finishedAt: string | null;
};

export type EditTimeMember = {
    id: number;
    name: string;
    avatar: string | null;
    isDeactivated: boolean;
};

export type EditTimeMemberGroups = {
    active: EditTimeMember[];
    deactivated: EditTimeMember[];
};

export type EditTimePageProps = {
    date: string;
    timezone: string;
    highlightedEntryId: number | null;
    summary: EditTimeSummary;
    entries: Paginator<TimeEntryRow>;
    notWorking: NotWorkingRow[];
    carriedOver: CarriedOverRow | null;
    timeline: EditTimeTimelineBand[];
    projects: EditTimeProjectOption[];
    hasStoredTimezone: boolean;
    members: EditTimeMemberGroups | null;
    selectedMemberId: number;
    viewerId: number;
    viewingSelf: boolean;
    canEdit: boolean;
    readOnlyReason: string | null;
};
