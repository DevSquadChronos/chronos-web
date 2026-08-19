<?php

declare(strict_types = 1);

namespace App\Actions\TaskTemplates;

use App\Http\Resources\TaskTemplateResource;
use App\Models\TaskTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListTaskTemplates
{
    /** @return LengthAwarePaginator<int, mixed> */
    public function handle(?string $search = null, ?string $sortDirection = null): LengthAwarePaginator
    {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return TaskTemplate::query()
            ->addSelect('task_templates.*')
            ->selectSub(
                fn(QueryBuilder $query) => $query
                    ->from('task_template_tasks')
                    ->selectRaw('count(*)')
                    ->whereColumn('task_template_tasks.task_template_id', 'task_templates.id'),
                'taskCount'
            )
            ->when($search, fn(Builder $query, string $search) => $query->search($search))
            ->when(
                $sortDirection,
                fn(Builder $query, string $sortDirection) => $query->orderBy('created_at', $sortDirection)->orderBy('name'),
                fn(Builder $query)                        => $query->orderBy('name')
            )
            ->paginate(15, ['*'], 'page')
            ->onEachSide(1)
            ->through(fn(TaskTemplate $taskTemplate) => new TaskTemplateResource($taskTemplate)->resolve())
            ->withQueryString();
    }
}
