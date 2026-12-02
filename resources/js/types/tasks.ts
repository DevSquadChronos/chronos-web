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
    taskCount: number;
};

export type ProjectJiraSync = {
    syncStatus: JiraSyncStatus;
    lastSyncedAt: string | null;
};

export type ProjectJira = {
    isLinked: boolean;
    siteUrl: string;
    selectedSprintId: string;
    sprints: JiraSprintGroup[];
};
