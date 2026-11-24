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
        labelKey: 'members.permissions.manageOrganization.label',
        descriptionKey: 'members.permissions.manageOrganization.description',
    },
    'manage members': {
        labelKey: 'members.permissions.manageMembers.label',
        descriptionKey: 'members.permissions.manageMembers.description',
    },
    'manage roles': {
        labelKey: 'members.permissions.manageRoles.label',
        descriptionKey: 'members.permissions.manageRoles.description',
    },
    'manage projects': {
        labelKey: 'members.permissions.manageProjects.label',
        descriptionKey: 'members.permissions.manageProjects.description',
    },
    'manage alerts': {
        labelKey: 'members.permissions.manageAlerts.label',
        descriptionKey: 'members.permissions.manageAlerts.description',
    },
    'manage team time': {
        labelKey: 'members.permissions.manageTeamTime.label',
        descriptionKey: 'members.permissions.manageTeamTime.description',
    },
    'view team screencasts': {
        labelKey: 'members.permissions.viewTeamScreencasts.label',
        descriptionKey: 'members.permissions.viewTeamScreencasts.description',
    },
    'view admin dashboard': {
        labelKey: 'members.permissions.viewAdminDashboard.label',
        descriptionKey: 'members.permissions.viewAdminDashboard.description',
    },
    'view team dashboard': {
        labelKey: 'members.permissions.viewTeamDashboard.label',
        descriptionKey: 'members.permissions.viewTeamDashboard.description',
    },
    'view user dashboard': {
        labelKey: 'members.permissions.viewUserDashboard.label',
        descriptionKey: 'members.permissions.viewUserDashboard.description',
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
