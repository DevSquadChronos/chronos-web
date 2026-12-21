<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Actions\TimeEntries\ResolveTimeSubject;
use App\Concerns\ResolvesCurrentOrganization;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

class ScreenshotPolicy
{
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly ResolveTimeSubject $resolveTimeSubject,
        private readonly ResolveMonitoringSettings $resolveMonitoringSettings,
    ) {}

    public function viewTeam(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ViewTeamScreencasts);
    }

    public function upload(User $user, Organization $organization): bool
    {
        if (!$user->isMemberOf($organization)) {
            return false;
        }

        return $this->resolveMonitoringSettings->handle($user->organizationRole($organization), $user)['screenshotCapture'];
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
        $organization = $this->currentOrganization();

        if (is_null($organization)) {
            return false;
        }

        $role = $user->organizationRoleSlug($organization);

        return in_array($role, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)
            || $this->resolveMonitoringSettings->handle()['membersCanDeleteScreenshots'];
    }

    private function teamSubjectFor(User $user, Screenshot $screenshot): ?TimeSubjectDTO
    {
        $timeEntry = $screenshot->timeEntry;

        $organization = $this->currentOrganization();

        if (is_null($organization) || !$this->viewTeam($user)) {
            return null;
        }

        $subject = $this->resolveTimeSubject->handle($organization, $user, $timeEntry->user_id);

        if (!$subject instanceof TimeSubjectDTO) {
            return null;
        }

        $visible = is_null($subject->projectIds) || in_array($timeEntry->project_id, $subject->projectIds, true);

        return $visible ? $subject : null;
    }
}
