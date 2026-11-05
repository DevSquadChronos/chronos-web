<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\Alert;
use App\Models\User;

class AlertPolicy
{
    use ResolvesCurrentOrganization;

    public function viewAny(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageAlerts);
    }

    public function create(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageAlerts);
    }

    public function update(User $user, Alert $alert): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageAlerts);
    }

    public function delete(User $user, Alert $alert): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageAlerts);
    }
}
