<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

/**
 * @phpstan-type Slice array{key: string, label: string, seconds: int, percentage: int}
 * @phpstan-type Sync array{status: string, pendingSeconds: int}
 * @phpstan-type ProjectPerson array{id: int, name: string, avatar: ?string, role: ?string, seconds: int, share: int}
 * @phpstan-type ProjectRow array{id: int, name: string, seconds: int, share: int, peopleCount: int, sync: Sync, people: array<int, ProjectPerson>}
 * @phpstan-type PersonProject array{id: int, name: string, seconds: int, share: int}
 * @phpstan-type PersonRow array{id: int, name: string, avatar: ?string, role: ?string, seconds: int, projectCount: int, mainProject: array{id: int, name: string}, projects: array<int, PersonProject>}
 */
class HoursByProjectDTO
{
    /**
     * @param array<int, Slice> $slices
     * @param array<int, ProjectRow> $projects
     * @param array<int, PersonRow> $people
     */
    public function __construct(
        public readonly int $totalSeconds,
        public readonly int $pendingSeconds,
        public readonly int $peopleCount,
        public readonly array $slices,
        public readonly array $projects,
        public readonly array $people,
    ) {}

    /** @return array{totalSeconds: int, pendingSeconds: int, projectCount: int, peopleCount: int, slices: array<int, Slice>, projects: array<int, ProjectRow>, people: array<int, PersonRow>} */
    public function toArray(): array
    {
        return [
            'totalSeconds'   => $this->totalSeconds,
            'pendingSeconds' => $this->pendingSeconds,
            'projectCount'   => count($this->projects),
            'peopleCount'    => $this->peopleCount,
            'slices'         => $this->slices,
            'projects'       => $this->projects,
            'people'         => $this->people,
        ];
    }
}
