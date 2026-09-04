import type { SortDirection } from '@/lib/query-string';

export type Member = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    role: string;
    permissions: string[];
    canView: boolean;
    canDeactivate: boolean;
    joinedAt: string;
    deactivatedAt: string | null;
};

export type PendingInvitation = {
    id: number;
    email: string;
    role: string;
    permissions: string[];
    invitedBy: string;
    createdAt: string;
    status: 'pending' | 'expired';
    expiresAt: string;
};

export type AllowedDomain = {
    id: number;
    domain: string;
    role: string;
    permissions: string[];
    createdAt: string;
    createdBy: string | null;
};

export type RoleOption = {
    value: string;
    label: string;
};

export type PersonOption = {
    value: string;
    label: string;
    avatar: string | null;
};

export type Permission = {
    key: string;
    label: string;
    description: string;
};

export type MembersFilters = {
    search: string | null;
    role: string | null;
    status: 'active' | 'deactivated';
    sort: SortDirection;
};

export type PendingFilters = {
    search: string | null;
    role: string | null;
    invitedBy: string | null;
    status: 'pending' | 'expired' | null;
    sort: SortDirection;
};
