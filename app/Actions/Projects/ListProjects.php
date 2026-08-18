<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Pagination\LengthAwarePaginator;

class ListProjects
{
    /** @return LengthAwarePaginator<int, mixed> */
    public function handle(?string $search = null, ?string $sortDirection = null): LengthAwarePaginator
    {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return Project::query()
            ->when($search, fn($query, $search) => $query->search($search))
            ->when(
                $sortDirection,
                fn($query, $sortDirection) => $query->orderBy('created_at', $sortDirection)->orderBy('name'),
                fn($query)                 => $query->orderBy('name')
            )
            ->paginate(15, ['*'], 'page')
            ->onEachSide(1)
            ->through(fn($project) => new ProjectResource($project)->resolve())
            ->withQueryString();
    }
}
