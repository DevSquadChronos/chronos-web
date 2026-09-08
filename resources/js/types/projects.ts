import type { SortDirection } from '@/lib/query-string';

export type ProjectStatus = 'active' | 'archived' | 'all';

export type Project = {
    id: number;
    name: string;
    description: string | null;
    isArchived: boolean;
    createdAt: string | null;
    memberCount: number;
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

export type ProjectMember = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    joinedAt: string | null;
};

export type AvailableMember = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
};

export type ProjectOption = {
    value: string;
    label: string;
};
