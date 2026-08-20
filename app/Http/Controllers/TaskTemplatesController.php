<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TaskTemplates\CreateTaskTemplate;
use App\Actions\TaskTemplates\ListTaskTemplates;
use App\Http\Requests\TaskTemplates\IndexRequest;
use App\Http\Requests\TaskTemplates\StoreRequest;
use App\Models\TaskTemplate;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TaskTemplatesController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request, ListTaskTemplates $listTaskTemplates): Response
    {
        $this->authorize('viewAny', TaskTemplate::class);

        $filters = $request->filters();

        return Inertia::render('task-templates', [
            'taskTemplates' => $listTaskTemplates->handle($filters['search'], $filters['sort']),
            'filters'       => $filters,
        ]);
    }

    public function store(StoreRequest $request, CreateTaskTemplate $createTaskTemplate): RedirectResponse
    {
        $createTaskTemplate->handle($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task template created.')]);

        return back();
    }
}
