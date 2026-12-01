<?php

declare(strict_types = 1);

namespace App\Actions\SuspiciousActivity;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Collection;

class ResolveSuspiciousCommandRecipients
{
    /**
     * The active admins of the organization who should be alerted about a suspicious command,
     * never the member who ran it. Shared by the desktop alert and the critical-command email.
     *
     * @return Collection<int, int>
     */
    public function handle(Organization $organization, int $actorUserId): Collection
    {
        return OrganizationUser::query()
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('organization_user.organization_id', $organization->id)
            ->whereNull('organization_user.deactivated_at')
            ->where('roles.slug', DefaultOrganizationRoles::ADMIN)
            ->where('organization_user.user_id', '!=', $actorUserId)
            ->pluck('organization_user.user_id')
            ->map(fn(mixed $id): int => (int) $id);
    }
}
