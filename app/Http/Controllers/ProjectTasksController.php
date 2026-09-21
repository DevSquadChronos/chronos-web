<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\CreateProjectTask;
use App\Actions\Projects\CreateProjectTasksFromTemplate;
use App\Http\Requests\Projects\DestroyTaskRequest;
use App\Http\Requests\Projects\StoreTaskRequest;
use App\Http\Requests\Projects\StoreTasksFromTemplateRequest;
use App\Http\Requests\Projects\UpdateTaskRequest;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;

class ProjectTasksController
{
    public function store(StoreTaskRequest $request, Project $project, CreateProjectTask $createProjectTask): RedirectResponse
    {
        $createProjectTask->handle($project, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task created.')]);

        return back();
    }

    public function storeFromTemplate(StoreTasksFromTemplateRequest $request, Project $project, CreateProjectTasksFromTemplate $action): RedirectResponse
    {
        $action->handle($project, $request->validated()['tasks']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tasks created from template.')]);

        return back();
    }

    public function update(UpdateTaskRequest $request, Project $project, Task $task): RedirectResponse
    {
        $validated = $request->validated();

        $assigneeIds = Arr::pull($validated, 'assignee_ids', []);

        $task->update($validated);
        $task->syncAssignees($assigneeIds);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task updated.')]);

        return back();
    }

    public function destroy(DestroyTaskRequest $request, Project $project, Task $task): RedirectResponse
    {
        $task->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task deleted.')]);

        return back();
    }
}
