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
    changedBy: { id: number; name: string } | null;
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
    entries: TimeEntryRow[];
    projects: EditTimeProjectOption[];
    hasStoredTimezone: boolean;
    members: EditTimeMemberGroups | null;
    selectedMemberId: number;
    viewerId: number;
    viewingSelf: boolean;
    canEdit: boolean;
    readOnlyReason: string | null;
};
