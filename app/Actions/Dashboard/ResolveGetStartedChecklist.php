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
     * Once every step is done the checklist is finished for good for every owner of the organization.
     *
     * @return array{projectCreated: bool, taskAdded: bool, teamInvited: bool}|null
     */
    public function handle(User $user, Organization $organization): ?array
    {
        $membership = $this->ownerMembership($user, $organization);

        if (!$membership instanceof OrganizationUser || $membership->hasDismissedGetStarted()) {
            return null;
        }

        $steps = $this->steps($organization);

        if ($this->isComplete($steps)) {
            $this->finishForOwners($organization);

            return null;
        }

        return $steps;
    }

    private function ownerMembership(User $user, Organization $organization): ?OrganizationUser
    {
        /** @var OrganizationUser|null $membership */
        $membership = OrganizationUser::query()
            ->forMember($organization, $user)
            ->first();

        return $membership?->hasRole(DefaultOrganizationRoles::OWNER) === true
            ? $membership
            : null;
    }

    private function finishForOwners(Organization $organization): void
    {
        OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('role_id', $organization->roleIdFor(DefaultOrganizationRoles::OWNER))
            ->whereNull('get_started_dismissed_at')
            ->update(['get_started_dismissed_at' => now()]);
    }

    /**
     * @return array{projectCreated: bool, taskAdded: bool, teamInvited: bool}
     */
    private function steps(Organization $organization): array
    {
        return [
            'projectCreated' => Project::query()->withoutCalendar()->exists(),
            'taskAdded'      => Task::query()->whereNull('calendar_event_id')->exists(),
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
