<?php

declare(strict_types = 1);

namespace App\Enums;

enum OrganizationPermission: string
{
    case ManageOrganization = 'manage organization';
    case ManageMembers      = 'manage members';
    case ManageRoles        = 'manage roles';
    case ManageProjects     = 'manage projects';
    case DeleteOrganization = 'delete organization';

    public function label(): string
    {
        return match ($this) {
            self::ManageOrganization => 'Manage settings',
            self::ManageMembers      => 'Manage members',
            self::ManageRoles        => 'Manage roles',
            self::ManageProjects     => 'Manage projects',
            self::DeleteOrganization => 'Delete organization',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ManageOrganization => 'Change organization settings',
            self::ManageMembers      => 'Invite and remove members',
            self::ManageRoles        => "Change a member's role",
            self::ManageProjects     => 'Create and manage projects',
            self::DeleteOrganization => 'Permanently delete the organization',
        };
    }
}
