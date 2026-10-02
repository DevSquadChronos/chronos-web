<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\TimeEntries\ResolveTimeSubject;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;

class ScreenshotPolicy
{
    public function __construct(private readonly ResolveTimeSubject $resolveTimeSubject) {}

    public function viewTeam(User $user): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $user->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamScreencasts);
    }

    public function manage(User $user, Screenshot $screenshot): bool
    {
        return $this->subjectFor($user, $screenshot)?->canWrite === true;
    }

    private function subjectFor(User $user, Screenshot $screenshot): ?TimeSubjectDTO
    {
        $timeEntry = $screenshot->timeEntry;

        if ($timeEntry->user_id === $user->id) {
            return TimeSubjectDTO::self($user);
        }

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
