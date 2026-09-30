<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Collection;

class ResolveTimeSubject
{
    public function __construct(private ResolveVisibleMembers $resolveVisibleMembers) {}

    public function handle(Organization $organization, User $actor, ?int $memberId): ?TimeSubjectDTO
    {
        if ($memberId === null || $memberId === $actor->id) {
            return TimeSubjectDTO::self($actor);
        }

        $visible = $this->resolveVisibleMembers->handle($organization, $actor);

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

    /** @return ?array<int, int> */
    private function projectRestrictionFor(Organization $organization, User $actor): ?array
    {
        $role = OrganizationUser::query()->forMember($organization, $actor)->value('role');

        return in_array($role, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)
            ? null
            : $actor->visibleProjectsIn($organization);
    }
}
