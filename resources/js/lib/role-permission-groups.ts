export type PermissionGroupName =
    | 'Organization'
    | 'Projects & Time'
    | 'Dashboards'
    | 'Destructive';

const PERMISSION_GROUPS: Record<string, PermissionGroupName> = {
    'manage organization': 'Organization',
    'manage members': 'Organization',
    'deactivate members': 'Organization',
    'manage roles': 'Organization',
    'manage projects': 'Projects & Time',
    'manage alerts': 'Projects & Time',
    'manage team time': 'Projects & Time',
    'approve time off': 'Projects & Time',
    'view team screencasts': 'Projects & Time',
    'view security events': 'Projects & Time',
    'view admin dashboard': 'Dashboards',
    'view team dashboard': 'Dashboards',
    'view user dashboard': 'Dashboards',
    'delete organization': 'Destructive',
};

export const PERMISSION_GROUP_ORDER: PermissionGroupName[] = [
    'Organization',
    'Projects & Time',
    'Dashboards',
    'Destructive',
];

export const PERMISSION_GROUP_LABEL_KEYS: Readonly<
    Record<PermissionGroupName, string>
> = {
    Organization: 'Organization',
    'Projects & Time': 'Projects & Time',
    Dashboards: 'Dashboards',
    Destructive: 'Destructive',
};

export function getPermissionGroup(key: string): PermissionGroupName {
    return PERMISSION_GROUPS[key] ?? 'Organization';
}
