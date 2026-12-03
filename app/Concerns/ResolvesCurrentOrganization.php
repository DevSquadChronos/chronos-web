<?php

declare(strict_types = 1);

namespace App\Concerns;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\Response;

trait ResolvesCurrentOrganization
{
    protected function currentOrganization(): ?Organization
    {
        /** @var Organization|null $organization */
        $organization = tenant();

        return $organization;
    }

    protected function hasCurrentOrganizationPermission(User $user, OrganizationPermission $permission): bool
    {
        $organization = $this->currentOrganization();

        return $organization !== null
            && $user->hasOrganizationPermission($organization, $permission);
    }

    /** Answers 404 when there is no current organization or the record belongs to another one, 403 when the permission is missing. */
    protected function authorizeCurrentOrganizationRecord(User $user, int $recordOrganizationId, OrganizationPermission $permission): Response
    {
        $organization = $this->currentOrganization();

        if (is_null($organization) || $recordOrganizationId !== $organization->id) {
            return Response::denyAsNotFound();
        }

        return $user->hasOrganizationPermission($organization, $permission)
            ? Response::allow()
            : Response::deny();
    }
}
