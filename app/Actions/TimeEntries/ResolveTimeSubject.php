<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ResolveTimeSubject
{
    /** @var array<string, ?Collection<int, User>> */
    private array $visibleCache = [];

    /** @var array<string, ?string> */
    private array $roleCache = [];

    public function handle(Organization $organization, User $actor, ?int $memberId): ?TimeSubjectDTO
    {
        if ($memberId === null || $memberId === $actor->id) {
            return TimeSubjectDTO::self($actor);
        }

        $visible = $this->visibleMembers($organization, $actor);

        if (!$visible instanceof Collection) {
            return null;
        }

        $member = $visible->first(fn(User $candidate): bool => $candidate->id === $memberId);

        if (!$member instanceof User) {
            return null;
        }

        return TimeSubjectDTO::other(
            member: $member,
            canWrite: $member->pivot->deactivated_at === null,
            projectIds: $this->projectRestrictionFor($organization, $actor),
        );
    }

    /** @return ?Collection<int, User> */
    public function visibleMembers(Organization $organization, User $actor): ?Collection
    {
        $key = $organization->id . ':' . $actor->id;

        if (array_key_exists($key, $this->visibleCache)) {
            return $this->visibleCache[$key];
        }

        return $this->visibleCache[$key] = $this->resolveVisibleMembers($organization, $actor);
    }

    /** @return ?Collection<int, User> */
    private function resolveVisibleMembers(Organization $organization, User $actor): ?Collection
    {
        if (!$actor->hasOrganizationPermission($organization, OrganizationPermission::ManageTeamTime)) {
            return null;
        }

        if ($this->reachesEveryMember($organization, $actor)) {
            return $this->roleOf($organization, $actor) === DefaultOrganizationRoles::OWNER
                ? $this->members($organization)
                : $this->membersExcludingOwner($organization);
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

    /** @return ?array<int, int> */
    private function projectRestrictionFor(Organization $organization, User $actor): ?array
    {
        return $this->reachesEveryMember($organization, $actor)
            ? null
            : $actor->visibleProjectsIn($organization);
    }

    private function reachesEveryMember(Organization $organization, User $actor): bool
    {
        return in_array(
            $this->roleOf($organization, $actor),
            [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN],
            true,
        );
    }

    private function roleOf(Organization $organization, User $actor): ?string
    {
        $key = $organization->id . ':' . $actor->id;

        if (array_key_exists($key, $this->roleCache)) {
            return $this->roleCache[$key];
        }

        /** @var ?string $role */
        $role = OrganizationUser::query()->forMember($organization, $actor)->value('role');

        return $this->roleCache[$key] = $role;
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
