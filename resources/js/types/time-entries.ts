import type { Paginator } from '@/types/pagination';

export type TimeEntryTask = {
    id: number;
    title: string;
    isAdHoc: boolean;
};

export type TimeEntryProject = {
    id: number;
    name: string;
};

export type TimeEntryRow = {
    id: number;
    startedAt: string;
    endedAt: string | null;
    trackedSeconds: number;
    project: TimeEntryProject;
    task: TimeEntryTask | null;
    reason: string | null;
    isManuallyAdjusted: boolean;
    isRunning: boolean;
    version: string;
};

export type EditTimeTaskOption = {
    id: number;
    title: string;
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

export type TimelineBand = {
    id: number;
    startedAt: string;
    endedAt: string | null;
    isManuallyAdjusted: boolean;
};

export type EditTimeSummary = {
    trackedSeconds: number;
    startedAt: string | null;
    finishedAt: string | null;
};

export type EditTimePageProps = {
    date: string;
    timezone: string;
    highlightedEntryId: number | null;
    summary: EditTimeSummary;
    entries: Paginator<TimeEntryRow>;
    notWorking: NotWorkingRow[];
    timeline: TimelineBand[];
    projects: EditTimeProjectOption[];
    hasStoredTimezone: boolean;
};
