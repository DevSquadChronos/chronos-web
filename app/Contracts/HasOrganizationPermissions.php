<?php

declare(strict_types = 1);

namespace App\Contracts;

use App\Enums\OrganizationPermission;

interface HasOrganizationPermissions
{
    public function hasPermission(OrganizationPermission $permission): bool;

    public function label(): string;
}
