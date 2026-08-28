<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AllowedDomainPolicy
{
    public function delete(User $user, OrganizationAllowedDomain $allowedDomain): Response
    {
        /** @var Organization|null $organization */
        $organization = tenant();

        if ($organization === null || $allowedDomain->organization_id !== $organization->id) {
            return Response::denyAsNotFound();
        }

        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers)
            ? Response::allow()
            : Response::deny();
    }
}
