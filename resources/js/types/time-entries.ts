export type TimeEntryTask = {
    id: number;
    title: string;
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
    isRunning: boolean;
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
    hasStoredTimezone: boolean;
};
