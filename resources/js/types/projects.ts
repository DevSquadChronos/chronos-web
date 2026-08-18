import type { SortDirection } from '@/lib/query-string';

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
};
