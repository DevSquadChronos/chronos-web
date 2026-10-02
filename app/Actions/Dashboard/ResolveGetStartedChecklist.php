<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

class ResolveGetStartedChecklist
{
    /**
     * @return array{projectCreated: bool, taskAdded: bool, teamInvited: bool, dismissible: bool}|null
     */
    public function handle(User $user, Organization $organization): ?array
    {
        $membership = $this->ownerMembership($user, $organization);

        if (!$membership instanceof OrganizationUser || $membership->hasDismissedGetStarted()) {
            return null;
        }

        $steps = $this->steps($organization);

        return [
            ...$steps,
            'dismissible' => $this->isComplete($steps),
        ];
    }

    public function isDismissableBy(User $user, Organization $organization): bool
    {
        return $this->ownerMembership($user, $organization) instanceof OrganizationUser
            && $this->isComplete($this->steps($organization));
    }

    public function ownerMembership(User $user, Organization $organization): ?OrganizationUser
    {
        /** @var OrganizationUser|null $membership */
        $membership = OrganizationUser::query()
            ->forMember($organization, $user)
            ->first();

        return $membership?->hasRole(DefaultOrganizationRoles::OWNER) === true
            ? $membership
            : null;
    }

    /**
     * @return array{projectCreated: bool, taskAdded: bool, teamInvited: bool}
     */
    private function steps(Organization $organization): array
    {
        return [
            'projectCreated' => Project::query()->exists(),
            'taskAdded'      => Task::query()->exists(),
            'teamInvited'    => $organization->users()->count() > 1
                || OrganizationInvitation::query()->where('organization_id', $organization->id)->exists(),
        ];
    }

    /**
     * @param  array{projectCreated: bool, taskAdded: bool, teamInvited: bool}  $steps
     */
    private function isComplete(array $steps): bool
    {
        return $steps['projectCreated']
            && $steps['taskAdded']
            && $steps['teamInvited'];
    }
}
