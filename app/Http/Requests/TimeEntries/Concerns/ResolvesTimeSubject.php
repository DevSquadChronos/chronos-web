<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries\Concerns;

use App\Actions\TimeEntries\ResolveTimeSubject;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Enums\OrganizationPermission;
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

        if (!is_null($requested)) {
            return $this->resolveRequested($organization, $actor, $requested);
        }

        $remembered = $this->rememberedMemberId();

        if (is_null($remembered) || $remembered === $actor->id) {
            return TimeSubjectDTO::self($actor);
        }

        return app(ResolveTimeSubject::class)->handle($organization, $actor, $remembered, $this->teamPermission())
            ?? TimeSubjectDTO::fallback($actor);
    }

    private function resolveRequested(Organization $organization, User $actor, int $requested): TimeSubjectDTO
    {
        $subject = app(ResolveTimeSubject::class)->handle($organization, $actor, $requested, $this->teamPermission());

        if (!$subject instanceof TimeSubjectDTO) {
            abort(404);
        }

        return $subject;
    }

    protected function teamPermission(): OrganizationPermission
    {
        return OrganizationPermission::ManageTeamTime;
    }

    protected function rememberedMemberId(): ?int
    {
        return null;
    }

    protected function abortUnlessSubjectIsWritable(): void
    {
        abort_unless($this->subject()->canWrite, 404);
    }

    protected function belongsToSubject(TimeEntry $entry): bool
    {
        return $entry->user_id === $this->subjectMember()->id;
    }
}
