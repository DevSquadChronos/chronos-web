import type { JiraSyncStatus } from '@/types/jira';

export type ProjectTask = {
    readonly id: number;
    readonly title: string;
    readonly description: string | null;
    readonly createdAt: string | null;
    readonly trackedSeconds: number;
};

export type JiraSprintState =
    | 'active'
    | 'future'
    | 'closed'
    | 'backlog'
    | 'epics';

export type JiraTaskRow = {
    readonly id: number;
    readonly key: string;
    readonly title: string;
    readonly epicName: string | null;
    readonly storyPoints: number | null;
    readonly trackedSeconds: number;
};

export type JiraSprintGroup = {
    readonly id: string;
    readonly name: string;
    readonly state: JiraSprintState;
    readonly taskCount: number;
};

export type ProjectJiraSync = {
    readonly syncStatus: JiraSyncStatus;
    readonly lastSyncedAt: string | null;
};

export type ProjectJiraAutomation = {
    readonly startUrl: string;
    readonly jiraProjects: readonly {
        readonly key: string;
        readonly automationUrl: string;
    }[];
    readonly backfillJql: string;
};

export type ProjectJira = {
    readonly isLinked: boolean;
    readonly siteUrl: string;
    readonly selectedSprintId: string;
    readonly sprints: readonly JiraSprintGroup[];
};
