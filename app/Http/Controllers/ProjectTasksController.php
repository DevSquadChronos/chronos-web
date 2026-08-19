<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\CreateProjectTask;
use App\Http\Requests\Projects\StoreTaskRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProjectTasksController
{
    public function store(StoreTaskRequest $request, Project $project, CreateProjectTask $createProjectTask): RedirectResponse
    {
        $createProjectTask->handle($project, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task created.')]);

        return back();
    }
}
