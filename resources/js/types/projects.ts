import type { SortDirection } from '@/lib/query-string';

export type ProjectStatus = 'active' | 'archived' | 'all';

export type Project = {
    id: number;
    name: string;
    description: string | null;
    isArchived: boolean;
    createdAt: string | null;
};

export type ProjectsFilters = {
    search: string | null;
    sort: SortDirection;
    status: ProjectStatus;
};

export type ProjectCounts = {
    active: number;
    archived: number;
};
