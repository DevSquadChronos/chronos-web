<?php

declare(strict_types = 1);

namespace App\Enums;

enum OrganizationRole: string
{
    case Owner   = 'owner';
    case Admin   = 'admin';
    case Manager = 'manager';
    case Member  = 'member';

    /** @return array<int, OrganizationPermission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => OrganizationPermission::cases(),
            self::Admin => [
                OrganizationPermission::ManageOrganization,
                OrganizationPermission::ManageMembers,
                OrganizationPermission::ManageRoles,
            ],
            self::Manager => [
                OrganizationPermission::ManageMembers,
            ],
            self::Member => [],
        };
    }

    public function hasPermission(OrganizationPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner   => 'Owner',
            self::Admin   => 'Admin',
            self::Manager => 'Manager',
            self::Member  => 'Member',
        };
    }
}
