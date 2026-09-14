import type { SortDirection } from '@/lib/query-string';

export type ProjectTab = 'all' | 'active' | 'archived';

export type ProjectManager = {
    id: number;
    name: string;
    avatar: string | null;
};

export type ProjectProgress = {
    completed: number;
    total: number;
};

export type ProjectMemberPreview = {
    id: number;
    name: string;
    avatar: string | null;
};

export type Project = {
    id: number;
    name: string;
    description: string | null;
    isArchived: boolean;
    status: 'active' | 'archived';
    createdAt: string | null;
    memberCount: number;
    manager: ProjectManager | null;
    members: ProjectMemberPreview[];
    progress: ProjectProgress;
};

export type ProjectsFilters = {
    tab: ProjectTab;
    search: string | null;
    sort: SortDirection;
    manager: string | null;
    members: string[];
};

export type ProjectCounts = {
    all: number;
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
