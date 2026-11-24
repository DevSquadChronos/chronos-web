<?php

declare(strict_types = 1);

namespace App\Support;

use App\Enums\OrganizationPermission;

class DefaultOrganizationRoles
{
    public const string OWNER = 'owner';

    public const string ADMIN = 'admin';

    public const string MANAGER = 'manager';

    public const string MEMBER = 'member';

    /** The name shown to the user: a built-in role keeps its English name in the database and is translated on display. */
    public static function displayName(string $name): string
    {
        return in_array($name, array_column(self::definitions(), 'name'), true) ? __($name) : $name;
    }

    /** @return array<int, string> */
    public static function builtIn(): array
    {
        return [self::OWNER, self::ADMIN, self::MANAGER, self::MEMBER];
    }

    /**
     * @return array<string, array{name: string, permissions: array<int, OrganizationPermission>}>
     */
    public static function definitions(): array
    {
        return [
            self::OWNER => [
                'name'        => 'Owner',
                'permissions' => array_values(array_filter(
                    OrganizationPermission::cases(),
                    fn(OrganizationPermission $permission) => !in_array($permission, self::blockedPermissions(self::OWNER), true)
                )),
            ],
            self::ADMIN => [
                'name'        => 'Workspace Admin',
                'permissions' => [
                    OrganizationPermission::ManageOrganization,
                    OrganizationPermission::ManageMembers,
                    OrganizationPermission::ManageRoles,
                    OrganizationPermission::ManageProjects,
                    OrganizationPermission::ManageAlerts,
                    OrganizationPermission::ManageTeamTime,
                    OrganizationPermission::ViewTeamScreencasts,
                    OrganizationPermission::ViewAdminDashboard,
                ],
            ],
            self::MANAGER => [
                'name'        => 'Product Manager',
                'permissions' => [
                    OrganizationPermission::ManageMembers,
                    OrganizationPermission::ManageTeamTime,
                    OrganizationPermission::ViewTeamScreencasts,
                    OrganizationPermission::ViewTeamDashboard,
                    OrganizationPermission::ViewUserDashboard,
                ],
            ],
            self::MEMBER => [
                'name'        => 'Developer',
                'permissions' => [
                    OrganizationPermission::ViewUserDashboard,
                ],
            ],
        ];
    }

    /** @return array<int, OrganizationPermission> */
    public static function blockedPermissions(string $slug): array
    {
        return self::seesOnlyTheAdminDashboard($slug)
            ? [OrganizationPermission::ViewTeamDashboard, OrganizationPermission::ViewUserDashboard]
            : [];
    }

    /** @return array<int, OrganizationPermission> */
    public static function requiredPermissions(string $slug): array
    {
        return self::seesOnlyTheAdminDashboard($slug) ? [OrganizationPermission::ViewAdminDashboard] : [];
    }

    /** @return array<int, OrganizationPermission> */
    public static function lockedPermissions(string $slug): array
    {
        return [...self::requiredPermissions($slug), ...self::blockedPermissions($slug)];
    }

    private static function seesOnlyTheAdminDashboard(string $slug): bool
    {
        return in_array($slug, [self::OWNER, self::ADMIN], true);
    }
}
