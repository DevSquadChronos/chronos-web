export type ProjectTask = {
    id: number;
    title: string;
    description: string | null;
    createdAt: string | null;
    trackedSeconds: number;
};

export type JiraSprintState =
    | 'active'
    | 'future'
    | 'closed'
    | 'backlog'
    | 'epics';

export type JiraSyncStatus = 'idle' | 'running' | 'completed' | 'failed';

export type JiraTaskRow = {
    id: number;
    key: string;
    title: string;
    epicName: string | null;
    storyPoints: number | null;
    trackedSeconds: number;
};

export type JiraSprintGroup = {
    id: string;
    name: string;
    state: JiraSprintState;
    startedAt: string | null;
    endedAt: string | null;
    openCount: number;
    doneCount: number;
    trackedSeconds: number;
    taskCount: number;
};

export type ProjectJira = {
    siteUrl: string;
    selectedSprintId: string;
    syncStatus: JiraSyncStatus;
    lastSyncedAt: string | null;
    sprints: JiraSprintGroup[];
};
