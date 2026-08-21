export type JiraConnectionStatus = 'not_connected' | 'connected';

export type JiraProjectOption = {
    id: string;
    key: string;
    name: string;
};

export type JiraConnection = {
    status: JiraConnectionStatus;
    siteUrl: string | null;
    siteHost: string | null;
    email: string | null;
    linkedProject: JiraProjectOption | null;
    connectedAt: string | null;
};
