import type { DashboardPeriod, DashboardWindow } from '@/types/dashboard';

export type MetricChange = {
    value: number;
    direction: 'up' | 'down' | 'flat';
} | null;

export type CompanyRole = { slug: string; name: string };

export type CompanyKpis = {
    trackedSeconds: number;
    trackedChange: MetricChange;
    avgPerPersonDaySeconds: number;
    avgPerPersonMonthSeconds: number;
    avgPerPersonChange: MetricChange;
    idlePercent: number;
    idleChange: MetricChange;
    trackingNow: number;
    activeMembers: number;
};

export type CompanyTimeByProject = {
    totalProjects: number;
    rows: {
        projectId: number;
        name: string;
        team: string | null;
        trackedSeconds: number;
        sharePercent: number;
        change: MetricChange;
        people: number;
    }[];
};

export type CompanyTimeAllocation = {
    trackedSeconds: number;
    categories: {
        key: 'project' | 'idle';
        seconds: number;
        sharePercent: number;
    }[];
    insight: { sharePercent: number; team: string } | null;
};

export type CompanyUtilization = {
    targetPercent: number;
    teams: {
        slug: string;
        name: string;
        trackedSeconds: number;
        expectedSeconds: number;
        percent: number | null;
        flag: 'over' | 'under' | null;
    }[];
};

export type CompanyOverwork = {
    over45h: number;
    weekends: number;
    lateNights: number;
    byTeam: { slug: string; name: string; people: number }[];
};

export type OverworkSignalKey = 'over45h' | 'weekends' | 'lateNights';

export type DashboardItemUser = {
    id: number;
    name: string;
    avatarUrl: string | null;
    value: string;
};

export type DashboardItemUsersResponse = {
    label: string;
    users: DashboardItemUser[];
};

export type CompanyManualTime = {
    people: number;
    totalSeconds: number;
};

export type CompanyFocus = {
    companyAverageSeconds: number | null;
    change: MetricChange;
    byTeam: { slug: string; name: string; averageSeconds: number }[];
};

export type NotReportingDevice = {
    id: number;
    userName: string;
    avatarUrl: string | null;
    computerName: string | null;
    lastSeenAt: string;
};

export type NotReportingDevicesResponse = {
    devices: NotReportingDevice[];
};

export type CompanyRisk = {
    externalDevices: { count: number };
    agentCoverage: { reporting: number; total: number };
};

export type SecurityItemPattern =
    | 'external_device'
    | 'suspicious_command'
    | 'artificial_activity'
    | 'git_remote_changed';

export type SecurityItem = {
    id: number;
    userId: number;
    name: string;
    pattern: SecurityItemPattern;
    action: string;
    startedAt: string;
    occurrences: number;
    computerName: string | null;
    details: Record<string, string | number | null>;
};

export type CompanyNeedsAttention = {
    highManualTime: {
        total: number;
        people: {
            userId: number;
            name: string;
            avatar: string | null;
            manualSeconds: number;
            trackedSeconds: number;
            share: number;
        }[];
    };
};

export type CompanyDashboardPageProps = {
    period: DashboardPeriod;
    window: DashboardWindow & { days: number };
    timezone: string;
    previous: { startDate: string; endDate: string };
    filters: { role: string | null };
    roles: CompanyRole[];
    companyName: string;
    kpis?: CompanyKpis;
    timeByProject?: CompanyTimeByProject;
    timeByProjectAll?: CompanyTimeByProject;
    timeAllocation?: CompanyTimeAllocation;
    utilization?: CompanyUtilization;
    manualTime?: CompanyManualTime;
    overwork?: CompanyOverwork;
    focus?: CompanyFocus;
    risk?: CompanyRisk;
    securityItems?: { data: SecurityItem[]; total: number };
    needsAttention?: CompanyNeedsAttention;
};
