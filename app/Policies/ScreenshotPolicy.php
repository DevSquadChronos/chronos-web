<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\TimeEntries\ResolveTimeSubject;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;

class ScreenshotPolicy
{
    public function __construct(private readonly ResolveTimeSubject $resolveTimeSubject) {}

    public function view(User $user, Screenshot $screenshot): bool
    {
        return $this->subjectFor($user, $screenshot) instanceof \App\DTO\TimeEntries\TimeSubjectDTO;
    }

    public function manage(User $user, Screenshot $screenshot): bool
    {
        if ($screenshot->timeEntry->user_id === $user->id) {
            return true;
        }

        $subject = $this->subjectFor($user, $screenshot);

        return $subject instanceof TimeSubjectDTO && $subject->canWrite;
    }

    private function subjectFor(User $user, Screenshot $screenshot): ?TimeSubjectDTO
    {
        $timeEntry = $screenshot->timeEntry;

        if ($timeEntry->user_id === $user->id) {
            return TimeSubjectDTO::self($user);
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
