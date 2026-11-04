export type JiraConnectionStatus = 'not_connected' | 'connected';

export type JiraProjectOption = {
    id: string;
    key: string;
    name: string;
};

export type JiraBoardOption = {
    id: string;
    name: string;
};

export type JiraSyncStatusValue = 'idle' | 'running' | 'completed' | 'failed';

export type JiraSyncInfo = {
    status: JiraSyncStatusValue;
    lastSyncedAt: string | null;
    summary: { imported: number; skipped: number } | null;
    error: string | null;
};

export type JiraConnection = {
    status: JiraConnectionStatus;
    siteUrl: string | null;
    siteHost: string | null;
    email: string | null;
    linkedProject: JiraProjectOption | null;
    connectedAt: string | null;
    board: JiraBoardOption | null;
    hoursPerPoint: number | null;
    sync: JiraSyncInfo | null;
};
