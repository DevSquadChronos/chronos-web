<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TaskTemplates\CreateTaskTemplate;
use App\Actions\TaskTemplates\UpdateTaskTemplate;
use App\Http\Requests\TaskTemplates\IndexRequest;
use App\Http\Requests\TaskTemplates\StoreRequest;
use App\Http\Requests\TaskTemplates\UpdateRequest;
use App\Http\Resources\TaskTemplateResource;
use App\Http\Resources\TaskTemplateTaskResource;
use App\Models\TaskTemplate;
use App\Models\TaskTemplateTask;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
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

    public function options(): JsonResponse
    {
        $this->authorize('viewAny', TaskTemplate::class);

        return response()->json(
            TaskTemplate::query()
                ->withCount('taskTemplateTasks as taskCount')
                ->orderBy('name')
                ->get()
                ->map(fn(TaskTemplate $taskTemplate) => new TaskTemplateResource($taskTemplate)->resolve())
        );
    }

    public function show(TaskTemplate $taskTemplate): Response
    {
        $this->authorize('view', $taskTemplate);

        return Inertia::render('task-templates/show', $this->taskTemplatePayload($taskTemplate));
    }

    public function edit(TaskTemplate $taskTemplate): JsonResponse
    {
        $this->authorize('update', $taskTemplate);

        return response()->json($this->taskTemplatePayload($taskTemplate));
    }

    public function store(StoreRequest $request, CreateTaskTemplate $createTaskTemplate): RedirectResponse
    {
        $createTaskTemplate->handle($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task template created.')]);

        return back();
    }

    public function update(UpdateRequest $request, TaskTemplate $taskTemplate, UpdateTaskTemplate $updateTaskTemplate): RedirectResponse
    {
        $updateTaskTemplate->handle($taskTemplate, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task template updated.')]);

        return back();
    }

    public function destroy(TaskTemplate $taskTemplate): RedirectResponse
    {
        $this->authorize('delete', $taskTemplate);

        $taskTemplate->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task template deleted.')]);

        return back();
    }

    /**
     * @return array{taskTemplate: array<string, mixed>, tasks: Collection<int, array<string, mixed>>}
     */
    private function taskTemplatePayload(TaskTemplate $taskTemplate): array
    {
        return [
            'taskTemplate' => new TaskTemplateResource($taskTemplate)->resolve(),
            'tasks'        => $taskTemplate->taskTemplateTasks()
                ->orderBy('id')
                ->get()
                ->map(fn(TaskTemplateTask $task) => TaskTemplateTaskResource::forTask($task)),
        ];
    }
}
