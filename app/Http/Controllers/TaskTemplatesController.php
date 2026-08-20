<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TaskTemplates\CreateTaskTemplate;
use App\Actions\TaskTemplates\ListTaskTemplateTasks;
use App\Http\Requests\TaskTemplates\IndexRequest;
use App\Http\Requests\TaskTemplates\StoreRequest;
use App\Http\Resources\TaskTemplateResource;
use App\Models\TaskTemplate;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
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

    public function show(TaskTemplate $taskTemplate, ListTaskTemplateTasks $listTaskTemplateTasks): Response
    {
        $this->authorize('view', $taskTemplate);

        return Inertia::render('task-templates/show', [
            'taskTemplate' => new TaskTemplateResource($taskTemplate)->resolve(),
            'tasks'        => $listTaskTemplateTasks->handle($taskTemplate),
        ]);
    }

    public function store(StoreRequest $request, CreateTaskTemplate $createTaskTemplate): RedirectResponse
    {
        $createTaskTemplate->handle($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task template created.')]);

        return back();
    }
}
