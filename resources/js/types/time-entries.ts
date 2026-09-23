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
    entries: TimeEntryRow[];
    projects: EditTimeProjectOption[];
    hasStoredTimezone: boolean;
};
