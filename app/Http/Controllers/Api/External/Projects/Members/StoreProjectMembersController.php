<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External\Projects\Members;

use App\Actions\Projects\AddProjectMembers;
use App\Http\Requests\Api\External\Projects\StoreProjectMembersRequest;
use App\Models\Project;
use Illuminate\Http\Response;

class StoreProjectMembersController
{
    public function __invoke(StoreProjectMembersRequest $request, int $projectId, AddProjectMembers $addProjectMembers): Response
    {
        $project = Project::query()->select(['id', 'organization_id'])->findOrFail($projectId);

        $addProjectMembers->handle($project, $request->userIds());

        return response()->noContent();
    }
}
