<?php

declare(strict_types = 1);

namespace App\Enums;

enum OrganizationPermission: string
{
    case ManageOrganization = 'manage organization';
    case ManageMembers      = 'manage members';
    case ManageRoles        = 'manage roles';
    case DeleteOrganization = 'delete organization';
}
