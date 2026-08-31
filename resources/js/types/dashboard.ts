export type ProjectOption = {
    value: string;
    label: string;
};

export type PersonOption = {
    value: string;
    label: string;
    avatar: string | null;
};

export type PersonOptionGroups = {
    active: PersonOption[];
    deactivated: PersonOption[];
};

export type DashboardFilters = {
    project: string | null;
    role: string | null;
    person: string | null;
};
