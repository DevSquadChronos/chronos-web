import type { DashboardWindow } from '@/types/dashboard';
import type { PersonOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

export type ReportPreset =
    | 'yesterday'
    | 'this-week'
    | 'last-week'
    | 'this-month';

export type ReportPeriod = ReportPreset | 'range';

export type ReportFilters = {
    teams: string[];
    people: string[];
    projects: string[];
};

export type ReportPersonOption = PersonOption & {
    role: string | null;
};

export type ReportPersonOptionGroups = {
    active: ReportPersonOption[];
    deactivated: ReportPersonOption[];
};

export type TeamOption = {
    value: string;
    label: string;
    count: number;
};

export type ReportTabOption = {
    value: string;
    label: string;
};

export type ReportsPageProps = {
    period: ReportPeriod;
    tab: string;
    tabs: ReportTabOption[];
    window: DashboardWindow;
    timezone: string;
    hasStoredTimezone: boolean;
    scope: 'organization' | 'projects';
    filters: ReportFilters;
    teamOptions: TeamOption[];
    projectOptions: ProjectOption[];
    personOptions: ReportPersonOptionGroups;
    hasPeople: boolean;
    estimateGroup: EstimateGroup;
    estimates: EstimatesReport | null;
    estimatesExportLimit: number;
};

export type EstimateGroup = 'sprint' | 'epic' | 'task';

export type EstimateAccuracy = 'on_plan' | 'over' | 'under';

export type EstimateRow = {
    key: string;
    label: string;
    taskKey: string | null;
    project: { id: number; name: string } | null;
    taskCount: number;
    points: number;
    estimatedSeconds: number;
    trackedSeconds: number;
    differenceSeconds: number;
    deviation: number;
    accuracy: EstimateAccuracy;
};

export type EstimatesTotal = {
    taskCount: number;
    points: number;
    estimatedSeconds: number;
    trackedSeconds: number;
    differenceSeconds: number;
    percentOfEstimate: number;
};

export type EstimatesReport = {
    group: EstimateGroup;
    rows: EstimateRow[];
    total: EstimatesTotal;
    unpointedCount: number;
};
