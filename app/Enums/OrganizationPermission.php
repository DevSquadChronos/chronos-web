<?php

declare(strict_types = 1);

namespace App\Enums;

enum OrganizationPermission: string
{
    case ManageOrganization  = 'manage organization';
    case ManageMembers       = 'manage members';
    case ManageRoles         = 'manage roles';
    case ManageProjects      = 'manage projects';
    case ManageTeamTime      = 'manage team time';
    case ViewTeamScreencasts = 'view team screencasts';

    public function label(): string
    {
        return match ($this) {
            self::ManageOrganization  => 'Manage settings',
            self::ManageMembers       => 'Manage members',
            self::ManageRoles         => 'Manage roles',
            self::ManageProjects      => 'Manage projects',
            self::ManageTeamTime      => 'Manage team time',
            self::ViewTeamScreencasts => 'View team screencasts',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ManageOrganization  => 'Change organization settings',
            self::ManageMembers       => 'Invite and remove members',
            self::ManageRoles         => "Change a member's role",
            self::ManageProjects      => 'Create and manage projects',
            self::ManageTeamTime      => "View and correct other members' time",
            self::ViewTeamScreencasts => "View other members' screencasts",
        };
    }
}
