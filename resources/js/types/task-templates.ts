import type { SortDirection } from '@/lib/query-string';

export type TaskTemplate = {
    id: number;
    name: string;
    description: string | null;
    taskCount: number;
    createdAt: string | null;
};

export type TaskTemplatesFilters = {
    search: string | null;
    sort: SortDirection;
};
