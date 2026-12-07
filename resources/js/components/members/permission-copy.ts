export type PermissionCopy = {
    readonly labelKey: string;
    readonly descriptionKey: string;
};

/**
 * Translation keys for each OrganizationPermission value. The backend label and
 * description are English-only, so the UI translates them by permission key and
 * falls back to the backend text for any permission without an entry.
 */
export const PERMISSION_COPY: Readonly<
    Partial<Record<string, PermissionCopy>>
> = {
    'manage organization': {
        labelKey: 'Manage settings',
        descriptionKey: 'Change organization settings',
    },
    'manage members': {
        labelKey: 'Manage members',
        descriptionKey: 'Invite and remove members',
    },
    'manage roles': {
        labelKey: 'Manage roles',
        descriptionKey: "Change a member's role",
    },
    'manage projects': {
        labelKey: 'Manage projects',
        descriptionKey: 'Create and manage projects',
    },
    'manage alerts': {
        labelKey: 'Manage alerts',
        descriptionKey: 'Create and manage alerts',
    },
    'manage team time': {
        labelKey: 'Manage team time',
        descriptionKey: "View and correct other members' time",
    },
    'view team screencasts': {
        labelKey: 'View team screencasts',
        descriptionKey: "View other members' screencasts",
    },
    'view admin dashboard': {
        labelKey: 'View admin dashboard',
        descriptionKey: 'View organization-wide time and activity',
    },
    'view team dashboard': {
        labelKey: 'View team dashboard',
        descriptionKey: "View and compare the team's time and activity",
    },
    'view user dashboard': {
        labelKey: 'View user dashboard',
        descriptionKey: 'View their own time and activity',
    },
};

type PermissionText = {
    readonly key: string;
    readonly label: string;
    readonly description: string;
};

/**
 * Replaces the backend label and description with translated copy wherever
 * a permission key has an entry in PERMISSION_COPY.
 */
export function localizePermissions<T extends PermissionText>(
    permissions: readonly T[],
    translate: (key: string) => string,
): T[] {
    return permissions.map((permission) => {
        const copy = PERMISSION_COPY[permission.key];

        return copy
            ? {
                  ...permission,
                  label: translate(copy.labelKey),
                  description: translate(copy.descriptionKey),
              }
            : permission;
    });
}
