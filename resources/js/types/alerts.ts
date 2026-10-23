export type AlertStatusFilter = 'all' | 'active' | 'paused';

export type AlertTypeValue = 'hourly' | 'estimate' | 'idle';

export type AlertRow = {
    id: number;
    name: string;
    type: AlertTypeValue;
    typeLabel: string;
    triggerSummary: string;
    projectsLabel: string;
    peopleLabel: string;
    reach: number;
    reachLabel: string;
    notifiesLabel: string;
    active: boolean;
};

export type AlertsFilters = {
    status: AlertStatusFilter;
    type: AlertTypeValue | null;
    search: string | null;
};

export type AlertCounts = {
    all: number;
    active: number;
    paused: number;
};

export type AlertsPageProps = {
    alerts: AlertRow[];
    filters: AlertsFilters;
    counts: AlertCounts;
};
