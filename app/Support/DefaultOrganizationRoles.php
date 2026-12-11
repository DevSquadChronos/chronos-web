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
                'permissions' => OrganizationPermission::cases(),
            ],
            self::ADMIN => [
                'name'        => 'Workspace Admin',
                'permissions' => [
                    OrganizationPermission::ManageOrganization,
                    OrganizationPermission::ManageMembers,
                    OrganizationPermission::DeactivateMembers,
                    OrganizationPermission::ManageRoles,
                    OrganizationPermission::ManageProjects,
                    OrganizationPermission::ManageAlerts,
                    OrganizationPermission::ManageTeamTime,
                    OrganizationPermission::ApproveTimeOff,
                    OrganizationPermission::ViewTeamScreencasts,
                    OrganizationPermission::ViewTeamDashboard,
                    OrganizationPermission::ViewUserDashboard,
                    OrganizationPermission::ViewSecurityEvents,
                ],
            ],
            self::MANAGER => [
                'name'        => 'Product Manager',
                'permissions' => [
                    OrganizationPermission::ManageMembers,
                    OrganizationPermission::ManageTeamTime,
                    OrganizationPermission::ApproveTimeOff,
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
}
