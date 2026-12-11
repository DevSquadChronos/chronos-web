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
    status: 'all' | 'active' | 'deactivated';
    sort: SortDirection;
};

export type PendingFilters = {
    search: string | null;
    role: string | null;
    status: 'pending' | 'expired' | null;
    sort: SortDirection;
};

export type MemberDetailTab =
    | 'roles-permissions'
    | 'usb-devices'
    | 'git-remotes';

export type UsbDeviceEvent = {
    id: number;
    action: 'connected' | 'removed';
    actionLabel: string;
    label: string;
    deviceIdentifier: string;
    vendor: string | null;
    model: string | null;
    vendorId: number | null;
    productId: number | null;
    capacityBytes: number | null;
    filesystem: string | null;
    fileSnapshotTotal: number | null;
    fileSnapshotTruncated: boolean;
    filesReceived: number;
    occurredAt: string;
};

export type GitRemoteEvent = {
    id: number;
    action: 'added' | 'changed' | 'removed';
    actionLabel: string;
    repositoryPath: string;
    repositoryName: string;
    remoteName: string;
    url: string;
    previousUrl: string | null;
    occurredAt: string;
};

export type UsbVolumeFile = {
    id: number;
    parentPath: string;
    name: string;
    isDirectory: boolean;
    sizeBytes: number | null;
};
