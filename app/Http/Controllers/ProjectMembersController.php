<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\AddProjectMembers;
use App\Actions\Projects\RemoveProjectMember;
use App\Http\Requests\Projects\StoreMembersRequest;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProjectMembersController
{
    use AuthorizesRequests;

    public function store(StoreMembersRequest $request, Project $project, AddProjectMembers $addProjectMembers): RedirectResponse
    {
        $addProjectMembers->handle($project, $request->userIds());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Members added.')]);

        return back();
    }

    public function destroy(Project $project, User $user, RemoveProjectMember $removeProjectMember): RedirectResponse
    {
        $this->authorize('addMembers', $project);

        $removeProjectMember->handle($project, $user->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member removed.')]);

        return back();
    }
}
