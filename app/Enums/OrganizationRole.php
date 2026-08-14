<?php

declare(strict_types = 1);

namespace App\Enums;

use App\Contracts\HasOrganizationPermissions;

enum OrganizationRole: string implements HasOrganizationPermissions
{
    case Owner = 'owner';

    public function hasPermission(OrganizationPermission $permission): bool
    {
        return true;
    }

    public function label(): string
    {
        return 'Owner';
    }
}
