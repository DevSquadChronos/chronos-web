<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\TimeEntries\ResolveTimeSubject;
use App\Concerns\ResolvesCurrentOrganization;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TimeEntryPolicy
{
    use ResolvesCurrentOrganization;

    public function __construct(private readonly ResolveTimeSubject $resolveTimeSubject) {}

    public function update(User $user, TimeEntry $timeEntry): Response
    {
        return $this->decide($user, $timeEntry);
    }

    public function delete(User $user, TimeEntry $timeEntry): Response
    {
        return $this->decide($user, $timeEntry);
    }

    private function decide(User $user, TimeEntry $timeEntry): Response
    {
        if ($timeEntry->isPto()) {
            return Response::deny(__('PTO entries are locked. They can\'t be edited or removed.'));
        }

        return $this->mayWrite($user, $timeEntry) ? Response::allow() : Response::deny();
    }

    private function mayWrite(User $user, TimeEntry $timeEntry): bool
    {
        if ($timeEntry->user_id === $user->id) {
            return true;
        }

        $organization = $this->currentOrganization();

        if (is_null($organization)) {
            return false;
        }

        $subject = $this->resolveTimeSubject->handle($organization, $user, $timeEntry->user_id);

        if (!$subject instanceof TimeSubjectDTO || !$subject->canWrite) {
            return false;
        }

        return is_null($subject->projectIds)
            || in_array($timeEntry->project_id, $subject->projectIds, true);
    }
}
