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
    /**
     * Note: `manager_id` only ever holds a `project_user.user_id` value, resolved
     * against the tenant connection. The matching `users` row (central connection)
     * MUST be fetched separately — never joined here, per Constitution Principle IV.
     *
     * @param array<int, int> $memberIds
     */
    public function forProjectsListing(
        ?ProjectStatus $status,
        ?string $search,
        ?string $sortDirection,
        ?int $managerId,
        array $memberIds
    ): self {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $this
            ->addSelect('projects.*')
            ->withCount('tasks')
            ->selectSub(
                fn(QueryBuilder $query) => $query
                    ->from('project_user')
                    ->selectRaw('count(*)')
                    ->whereColumn('project_user.project_id', 'projects.id'),
                'memberCount'
            )
            ->selectSub($this->earliestMemberIdSubquery(), 'manager_id')
            ->when(
                $status instanceof ProjectStatus,
                fn(self $query) => $query->when(
                    $status === ProjectStatus::Archived,
                    fn(self $query) => $query->archived(),
                    fn(self $query) => $query->active()
                )
            )
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->when($managerId !== null, fn(self $query) => $query->whereManagerIs($managerId))
            ->when(
                $memberIds !== [],
                fn(self $query) => $query->whereExists(
                    fn(QueryBuilder $subQuery) => $subQuery
                        ->selectRaw('1')
                        ->from('project_user as pu_members')
                        ->whereColumn('pu_members.project_id', 'projects.id')
                        ->whereIn('pu_members.user_id', $memberIds)
                )
            )
            ->when(
                $sortDirection,
                fn(self $query, string $sortDirection) => $query->orderBy('created_at', $sortDirection)->orderBy('name'),
                fn(self $query)                        => $query->orderBy('name')
            );
    }

    /**
     * The `project_user.user_id` of the earliest-joined member for the
     * correlated `projects.id` row — this codebase's definition of "Manager"
     * (see research.md). Shared between the `manager_id` select and the
     * `manager` filter so both agree on the same definition.
     *
     * @return \Closure(QueryBuilder): QueryBuilder
     */
    private function earliestMemberIdSubquery(): \Closure
    {
        return fn(QueryBuilder $query) => $query
            ->from('project_user')
            ->select('user_id')
            ->whereColumn('project_user.project_id', 'projects.id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(1);
    }

    private function whereManagerIs(int $managerId): self
    {
        $this->getQuery()->where($this->earliestMemberIdSubquery(), '=', $managerId);

        return $this;
    }
}
