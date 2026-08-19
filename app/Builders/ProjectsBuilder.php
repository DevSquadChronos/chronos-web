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
    public function forProjectsListing(ProjectStatus $status, ?string $search, ?string $sortDirection): self
    {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $this
            ->addSelect('projects.*')
            ->selectSub(
                fn(QueryBuilder $query) => $query
                    ->from('project_user')
                    ->selectRaw('count(*)')
                    ->whereColumn('project_user.project_id', 'projects.id'),
                'memberCount'
            )
            ->when(
                $status === ProjectStatus::Archived,
                fn(self $query) => $query->archived(),
                fn(self $query) => $query->active()
            )
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->when(
                $sortDirection,
                fn(self $query, string $sortDirection) => $query->orderBy('created_at', $sortDirection)->orderBy('name'),
                fn(self $query)                        => $query->orderBy('name')
            );
    }
}
