<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Enums\ProjectStatus;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListProjects
{
    /** @return LengthAwarePaginator<int, mixed> */
    public function handle(
        ProjectStatus $status,
        ?string $search = null,
        ?string $sortDirection = null,
        string $pageName = 'page'
    ): LengthAwarePaginator {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return Project::query()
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
                fn(Builder $query) => $query->archived(),
                fn(Builder $query) => $query->active()
            )
            ->when($search, fn($query, $search) => $query->search($search))
            ->when(
                $sortDirection,
                fn($query, $sortDirection) => $query->orderBy('created_at', $sortDirection)->orderBy('name'),
                fn($query)                 => $query->orderBy('name')
            )
            ->paginate(15, ['*'], $pageName)
            ->onEachSide(1)
            ->through(fn($project) => new ProjectResource($project)->resolve())
            ->withQueryString();
    }
}
