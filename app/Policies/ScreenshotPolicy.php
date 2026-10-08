<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Actions\TimeEntries\ResolveTimeSubject;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Screenshot;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

class ScreenshotPolicy
{
    public function __construct(
        private readonly ResolveTimeSubject $resolveTimeSubject,
        private readonly ResolveMonitoringSettings $resolveMonitoringSettings,
    ) {}

    public function viewTeam(User $user): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $user->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamScreencasts);
    }

    public function delete(User $user, Screenshot $screenshot): bool
    {
        if ($screenshot->timeEntry->user_id === $user->id) {
            return $this->canDeleteOwn($user);
        }

        return $this->teamSubjectFor($user, $screenshot)?->canWrite === true;
    }

    private function canDeleteOwn(User $user): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        $role = OrganizationUser::query()->forMember($organization, $user)->value('role');

        return in_array($role, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)
            || $this->resolveMonitoringSettings->handle()['membersCanDeleteScreenshots'];
    }

    private function teamSubjectFor(User $user, Screenshot $screenshot): ?TimeSubjectDTO
    {
        $timeEntry = $screenshot->timeEntry;

        if (!$this->viewTeam($user)) {
            return null;
        }

        /** @var Organization $organization */
        $organization = tenant();

        $subject = $this->resolveTimeSubject->handle($organization, $user, $timeEntry->user_id);

        if (!$subject instanceof TimeSubjectDTO) {
            return null;
        }

        $visible = $subject->projectIds === null || in_array($timeEntry->project_id, $subject->projectIds, true);

        return $visible ? $subject : null;
    }
}
