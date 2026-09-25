<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries\Concerns;

use App\Actions\TimeEntries\ResolveTimeSubject;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;

trait ResolvesTimeSubject
{
    private ?TimeSubjectDTO $resolvedSubject = null;

    public function subject(): TimeSubjectDTO
    {
        return $this->resolvedSubject ??= $this->resolveSubject();
    }

    public function subjectMember(): User
    {
        return $this->subject()->member;
    }

    protected function requestedMemberId(): ?int
    {
        $member = $this->integer('member');

        return $member > 0 ? $member : null;
    }

    protected function resolveSubject(): TimeSubjectDTO
    {
        /** @var User $actor */
        $actor = $this->user();

        /** @var Organization $organization */
        $organization = tenant();

        $requested = $this->requestedMemberId();

        if ($requested !== null) {
            return $this->resolveRequested($organization, $actor, $requested);
        }

        $remembered = $this->rememberedMemberId();

        if ($remembered === null || $remembered === $actor->id) {
            return TimeSubjectDTO::self($actor);
        }

        return app(ResolveTimeSubject::class)->handle($organization, $actor, $remembered)
            ?? TimeSubjectDTO::fallback($actor);
    }

    private function resolveRequested(Organization $organization, User $actor, int $requested): TimeSubjectDTO
    {
        $subject = app(ResolveTimeSubject::class)->handle($organization, $actor, $requested);

        if (!$subject instanceof TimeSubjectDTO) {
            abort(404);
        }

        return $subject;
    }

    protected function rememberedMemberId(): ?int
    {
        return null;
    }

    protected function abortUnlessSubjectIsWritable(): void
    {
        abort_unless($this->subject()->canWrite, 404);
    }

    protected function ownsAndMayWriteEntry(TimeEntry $entry): bool
    {
        $subject = $this->subject();

        if (!$subject->canWrite || $entry->user_id !== $subject->member->id) {
            return false;
        }

        return $subject->projectIds === null
            || in_array($entry->project_id, $subject->projectIds, true);
    }
}
