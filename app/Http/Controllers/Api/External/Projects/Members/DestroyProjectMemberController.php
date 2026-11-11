<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External\Projects\Members;

use App\Actions\Projects\RemoveProjectMember;
use App\Models\Project;
use Illuminate\Http\Response;

class DestroyProjectMemberController
{
    public function __invoke(int $projectId, int $userId, RemoveProjectMember $removeProjectMember): Response
    {
        $project = Project::query()->findOrFail($projectId);

        $removeProjectMember->handle($project, $userId);

        return response()->noContent();
    }
}
