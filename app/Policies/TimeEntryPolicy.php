<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\TimeEntries\ResolveTimeSubject;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;

class TimeEntryPolicy
{
    public function __construct(private readonly ResolveTimeSubject $resolveTimeSubject) {}

    public function update(User $user, TimeEntry $timeEntry): bool
    {
        return $this->mayWrite($user, $timeEntry);
    }

    public function delete(User $user, TimeEntry $timeEntry): bool
    {
        return $this->mayWrite($user, $timeEntry);
    }

    private function mayWrite(User $user, TimeEntry $timeEntry): bool
    {
        if ($timeEntry->user_id === $user->id) {
            return true;
        }

        /** @var Organization $organization */
        $organization = tenant();

        $subject = $this->resolveTimeSubject->handle($organization, $user, $timeEntry->user_id);

        if (!$subject instanceof TimeSubjectDTO || !$subject->canWrite) {
            return false;
        }

        return $subject->projectIds === null
            || in_array($timeEntry->project_id, $subject->projectIds, true);
    }
}
