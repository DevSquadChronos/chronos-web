<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\ProjectUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Collection;

class ResolveVisibleMembers
{
    /** @return ?Collection<int, User> */
    public function handle(
        Organization $organization,
        User $actor,
        OrganizationPermission $permission = OrganizationPermission::ManageTeamTime,
    ): ?Collection {
        if (!$actor->hasOrganizationPermission($organization, $permission)) {
            return null;
        }

        return match ($actor->organizationRoleSlug($organization)) {
            DefaultOrganizationRoles::OWNER => $this->members($organization),
            DefaultOrganizationRoles::ADMIN => $this->membersExcludingOwner($organization),
            default                         => $this->reachablePeers($organization, $actor),
        };
    }

    /**
     * Any other role sees the non-owner members who share a project with the actor, and only
     * when that reaches someone besides the actor.
     *
     * @return ?Collection<int, User>
     */
    private function reachablePeers(Organization $organization, User $actor): ?Collection
    {
        $reachableIds = $this->projectPeersOf($organization, $actor);

        $peers = $this
            ->membersExcludingOwner($organization)
            ->filter(fn(User $member): bool => in_array($member->id, $reachableIds, true))
            ->values();

        return $peers->contains(fn(User $member): bool => $member->id !== $actor->id)
            ? $peers
            : null;
    }

    /** @return Collection<int, User> */
    private function members(Organization $organization): Collection
    {
        /** @var Collection<int, User> */
        return $organization->users()->orderBy('name')->get();
    }

    /** @return Collection<int, User> */
    private function membersExcludingOwner(Organization $organization): Collection
    {
        $ownerRoleId = $organization->roleIdFor(DefaultOrganizationRoles::OWNER);

        return $this
            ->members($organization)
            ->reject(fn(User $member): bool => $member->pivot->role_id === $ownerRoleId)
            ->values();
    }

    /** @return array<int, int> */
    private function projectPeersOf(Organization $organization, User $actor): array
    {
        $projectIds = $actor->visibleProjectsIn($organization);

        /** @var array<int, int> */
        return ProjectUser::query()
            ->where('organization_id', $organization->id)
            ->whereIn('project_id', $projectIds)
            ->pluck('user_id')
            ->push($actor->id)
            ->unique()
            ->values()
            ->all();
    }
}
