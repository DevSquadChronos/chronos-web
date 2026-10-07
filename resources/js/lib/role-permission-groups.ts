export type PermissionGroupName =
    | 'Organization'
    | 'Projects & Time'
    | 'Destructive';

const PERMISSION_GROUPS: Record<string, PermissionGroupName> = {
    'manage organization': 'Organization',
    'manage members': 'Organization',
    'manage roles': 'Organization',
    'manage projects': 'Projects & Time',
    'manage team time': 'Projects & Time',
    'view team screencasts': 'Projects & Time',
    'delete organization': 'Destructive',
};

export const PERMISSION_GROUP_ORDER: PermissionGroupName[] = [
    'Organization',
    'Projects & Time',
    'Destructive',
];

export function getPermissionGroup(key: string): PermissionGroupName {
    return PERMISSION_GROUPS[key] ?? 'Organization';
}
