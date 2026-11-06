<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @extends Builder<Project>
 */
class ProjectsBuilder extends Builder
{
    /** @param array<int, int> $memberIds */
    public function forProjectsListing(
        ?ProjectStatus $status,
        ?string $search,
        ?string $sortDirection,
        array $memberIds
    ): self {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $this
            ->withoutCalendar()
            ->addSelect('projects.*')
            ->selectSub(
                fn(QueryBuilder $query) => $query
                    ->from('project_user')
                    ->selectRaw('count(*)')
                    ->whereColumn('project_user.project_id', 'projects.id'),
                'memberCount'
            )
            ->when(
                $status instanceof ProjectStatus,
                fn(self $query) => $query->when(
                    $status === ProjectStatus::Archived,
                    fn(self $query) => $query->archived(),
                    fn(self $query) => $query->active()
                )
            )
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->forMembers($memberIds)
            ->when(
                $sortDirection,
                fn(self $query, string $sortDirection) => $query->orderBy('created_at', $sortDirection)->orderBy('name'),
                fn(self $query)                        => $query->orderBy('name')
            );
    }

    public function liveForMember(int $userId): self
    {
        return $this
            ->whereNull('projects.archived_at')
            ->withoutCalendar()
            ->whereExists(
                fn(QueryBuilder $subQuery) => $subQuery
                    ->selectRaw('1')
                    ->from('project_user')
                    ->whereColumn('project_user.project_id', 'projects.id')
                    ->where('project_user.user_id', $userId)
            );
    }

    public function withoutCalendar(): self
    {
        return $this->where('projects.is_calendar', false);
    }

    /** @param array<int, int> $memberIds */
    public function forMembers(array $memberIds): self
    {
        return $this->when(
            $memberIds !== [],
            fn(self $query) => $query->whereExists(
                fn(QueryBuilder $subQuery) => $subQuery
                    ->selectRaw('1')
                    ->from('project_user as pu_members')
                    ->whereColumn('pu_members.project_id', 'projects.id')
                    ->whereIn('pu_members.user_id', $memberIds)
            )
        );
    }
}
