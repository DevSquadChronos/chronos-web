<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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

        /** @var ?string $role */
        $role = OrganizationUser::query()->forMember($organization, $actor)->value('role');

        if ($role === DefaultOrganizationRoles::OWNER) {
            return $this->members($organization);
        }

        if ($role === DefaultOrganizationRoles::ADMIN) {
            return $this->membersExcludingOwner($organization);
        }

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
        /** @var Collection<int, User> $members */
        $members = $organization->users()->orderBy('name')->get();

        return $members;
    }

    /** @return Collection<int, User> */
    private function membersExcludingOwner(Organization $organization): Collection
    {
        return $this
            ->members($organization)
            ->reject(fn(User $member): bool => $member->pivot->role === DefaultOrganizationRoles::OWNER)
            ->values();
    }

    /** @return array<int, int> */
    private function projectPeersOf(Organization $organization, User $actor): array
    {
        $projectIds = $actor->visibleProjectsIn($organization);

        /** @var array<int, int> $peers */
        $peers = $organization->run(
            fn() => DB::table('project_user')
                ->whereIn('project_id', $projectIds)
                ->pluck('user_id')
                ->push($actor->id)
                ->unique()
                ->values()
                ->all()
        );

        return $peers;
    }
}
