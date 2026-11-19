import type { PersonOption, RoleOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';
import type { CaptureResource } from '@/types/screencasts';

export type DashboardPeriod =
    | 'today'
    | 'yesterday'
    | '7d'
    | '30d'
    | 'week'
    | 'month'
    | 'range';

export type DashboardWindow = {
    startDate: string;
    endDate: string;
    isSingleDay: boolean;
};

export type DashboardProjectSlice = {
    key: string;
    label: string;
    seconds: number;
    percentage: number;
};

export type DashboardTopProjects = {
    totalSeconds: number;
    slices: DashboardProjectSlice[];
};

export type DashboardTask = {
    key: string;
    title: string | null;
    projectId: number;
    projectName: string;
    seconds: number;
};

export type DashboardTopTasks = {
    tasks: DashboardTask[];
};

export type DashboardUsageItem = {
    key: string;
    kind: 'website' | 'application';
    name: string;
    seconds: number;
};

export type PersonOptionGroups = {
    active: PersonOption[];
    deactivated: PersonOption[];
};

export type DashboardTracker = {
    launchUrl: string;
    downloadUrl: string | null;
};

export type TeamDashboardFilters = {
    projects: string[];
    roles: string[];
    people: string[];
};

export type TeamDashboardPageProps = {
    period: DashboardPeriod;
    window: DashboardWindow;
    timezone: string;
    hasStoredTimezone: boolean;
    scope: 'organization' | 'projects';
    filters: TeamDashboardFilters;
    projectOptions: ProjectOption[];
    roleOptions: RoleOption[];
    personOptions: PersonOptionGroups;
    canViewTeamScreencasts: boolean;
};

export type TeamDashboardSummary = {
    trackedSeconds: number;
    manualSeconds: number;
    idleSeconds: number;
    meetingSeconds: number;
    peopleCount: number;
    workingNowCount: number;
};

export type TeamDashboardPersonRow = {
    userId: number;
    name: string;
    avatar: string | null;
    isDeactivated: boolean;
    isWorkingNow: boolean;
    trackedSeconds: number;
    manualSeconds: number;
    idleSeconds: number;
    meetingSeconds: number;
    daysAbsent: number;
};

export type TeamDashboardComparePeople = {
    rows: TeamDashboardPersonRow[];
};

export type TeamDashboardAlert =
    | {
          type: 'idle';
          userId: number;
          name: string;
          idlePercent: number;
          idleSeconds: number;
      }
    | { type: 'absent'; days: number; names: string[] };

export type TeamDashboardUnusualActivity = {
    alerts: TeamDashboardAlert[];
};

export type TeamDashboardScreencast = CaptureResource & {
    person: { id: number; name: string; avatar: string | null };
};

export type TeamDashboardRecentScreencasts = {
    data: TeamDashboardScreencast[];
};
