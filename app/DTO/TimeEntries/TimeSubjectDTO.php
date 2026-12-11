<?php

declare(strict_types = 1);

namespace App\DTO\TimeEntries;

use App\Models\User;

class TimeSubjectDTO
{
    /** @param ?array<int, int> $projectIds */
    public function __construct(
        public readonly User $member,
        public readonly bool $isSelf,
        public readonly bool $canWrite,
        public readonly ?array $projectIds,
        public readonly bool $fellBack = false,
    ) {}

    public static function self(User $member, bool $canWrite = true): self
    {
        return new self(member: $member, isSelf: true, canWrite: $canWrite, projectIds: null);
    }

    /** @param ?array<int, int> $projectIds */
    public static function other(User $member, bool $canWrite, ?array $projectIds): self
    {
        return new self(member: $member, isSelf: false, canWrite: $canWrite, projectIds: $projectIds);
    }

    public static function fallback(User $member): self
    {
        return new self(member: $member, isSelf: true, canWrite: true, projectIds: null, fellBack: true);
    }

    public function restrictsProjects(): bool
    {
        return $this->projectIds !== null;
    }
}
