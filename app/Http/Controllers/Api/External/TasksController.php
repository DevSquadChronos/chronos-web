<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External;

use App\Http\Requests\Api\External\ListTasksRequest;
use App\Http\Resources\Api\External\TaskResource;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TasksController
{
    public function __invoke(ListTasksRequest $request): AnonymousResourceCollection
    {
        $tasks = Task::query()
            ->with('project:id,archived_at')
            ->when($request->filled('project_id'), fn(Builder $query) => $query->where('project_id', $request->integer('project_id')))
            ->when($request->filled('modified_since'), fn(Builder $query) => $query->where('updated_at', '>=', CarbonImmutable::parse($request->string('modified_since')->toString())->utc()))
            ->orderBy('id')
            ->cursorPaginate($request->integer('limit', 200))
            ->withQueryString();

        return TaskResource::collection($tasks);
    }
}
