<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Project>
 */
class ProjectsBuilder extends Builder
{
    public function forProjectsListing(ProjectStatus $status, ?string $search, ?string $sortDirection): self
    {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $this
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
