<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;

/**
 * @extends Builder<Project>
 */
class ProjectsBuilder extends Builder
{
    /** @param array<int, int> $memberIds */
    public function forProjectsListing(
        ?ProjectStatus $status,
        ?string $search,
        array $memberIds,
        ?int $managerId
    ): self {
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
            ->with('managers:users.id,users.name,users.avatar,users.avatar_path')
            ->withCount([
                'tasks as taskCount',
                'tasks as doneTaskCount' => fn(Builder $query) => $query->whereNotNull('completed_at'),
            ])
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
            ->forManager($managerId)
            ->orderBy('name');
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

    public function forManager(?int $managerId): self
    {
        return $this->when(
            !is_null($managerId),
            fn(self $query) => $query->whereExists(
                fn(QueryBuilder $subQuery) => $this->managerMemberships($subQuery)
                    ->selectRaw('1')
                    ->where('pu_managers.user_id', $managerId)
            )
        );
    }

    private function managerMemberships(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->from('project_user as pu_managers')
            ->join('organization_user', fn(JoinClause $join) => $join
                ->on('organization_user.user_id', '=', 'pu_managers.user_id')
                ->on('organization_user.organization_id', '=', 'pu_managers.organization_id'))
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->whereNull('organization_user.deactivated_at')
            ->where('roles.slug', DefaultOrganizationRoles::MANAGER)
            ->whereColumn('pu_managers.project_id', 'projects.id');
    }
}
