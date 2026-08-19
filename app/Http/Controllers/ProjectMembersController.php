<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\AddProjectMembers;
use App\Http\Requests\Projects\StoreMembersRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProjectMembersController
{
    public function store(StoreMembersRequest $request, Project $project, AddProjectMembers $addProjectMembers): RedirectResponse
    {
        $addProjectMembers->handle($project, $request->userIds());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Members added.')]);

        return back();
    }
}
