<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\OrganizationAllowedDomain;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AllowedDomainPolicy
{
    use ResolvesCurrentOrganization;

    public function delete(User $user, OrganizationAllowedDomain $allowedDomain): Response
    {
        return $this->authorizeCurrentOrganizationRecord($user, $allowedDomain->organization_id, OrganizationPermission::ManageMembers);
    }
}
