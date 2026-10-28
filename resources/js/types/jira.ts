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
};

export type JiraIntegrationPageProps = {
    readonly jira: JiraConnectionProps | null;
    readonly jiraProjects: JiraProjectRow[];
};
