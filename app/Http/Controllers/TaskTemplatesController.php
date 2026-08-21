<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\TaskTemplates\IndexRequest;
use App\Http\Resources\TaskTemplateResource;
use App\Models\TaskTemplate;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Inertia\Inertia;
use Inertia\Response;

class TaskTemplatesController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request): Response
    {
        $this->authorize('viewAny', TaskTemplate::class);

        $filters = $request->filters();

        return Inertia::render('task-templates', [
            'taskTemplates' => TaskTemplate::query()
                ->forTaskTemplatesListing($filters['search'], $filters['sort'])
                ->paginate(15, ['*'], 'page')
                ->onEachSide(1)
                ->through(fn(TaskTemplate $taskTemplate) => new TaskTemplateResource($taskTemplate)->resolve())
                ->withQueryString(),
            'filters' => $filters,
        ]);
    }
}
