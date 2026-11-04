export type JiraSyncStatus = 'idle' | 'running' | 'completed' | 'failed';

export type JiraConnectionProps = {
    readonly site: string;
    readonly connectedBy: string | null;
    readonly connectedAt: string;
    readonly lastSyncedAt: string | null;
    readonly syncStatus: JiraSyncStatus;
    readonly lastSyncError: string | null;
};

export type JiraProjectRow = {
    readonly id: number;
    readonly key: string;
    readonly name: string;
    readonly isNew: boolean;
    readonly chronosProjectId: number | null;
    readonly hoursPerPoint: number | null;
};

export type ChronosProjectOption = {
    readonly id: number;
    readonly name: string;
    readonly archived: boolean;
};

export type JiraIntegrationPageProps = {
    readonly jira: JiraConnectionProps | null;
    readonly jiraProjects: JiraProjectRow[];
    readonly chronosProjects: ChronosProjectOption[];
};
