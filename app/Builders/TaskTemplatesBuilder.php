<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\TaskTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @extends Builder<TaskTemplate>
 */
class TaskTemplatesBuilder extends Builder
{
    public function forTaskTemplatesListing(?string $search, ?string $sortDirection): self
    {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $this
            ->addSelect('task_templates.*')
            ->selectSub(
                fn(QueryBuilder $query) => $query
                    ->from('task_template_tasks')
                    ->selectRaw('count(*)')
                    ->whereColumn('task_template_tasks.task_template_id', 'task_templates.id'),
                'taskCount'
            )
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->when(
                $sortDirection,
                fn(self $query, string $sortDirection) => $query->orderBy('created_at', $sortDirection)->orderBy('name'),
                fn(self $query)                        => $query->orderBy('name')
            );
    }
}
