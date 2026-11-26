<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External\Projects\Members;

use App\Http\Resources\Api\External\UserResource;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ProjectMembersController
{
    public function __invoke(int $projectId): AnonymousResourceCollection
    {
        $project = Project::query()->select('id')->findOrFail($projectId);

        /** @var Organization $organization */
        $organization = tenant();

        return UserResource::collection(
            $organization->users()
                ->whereIn('users.id', DB::table('project_user')->where('project_id', $project->id)->select('user_id'))
                ->orderBy('users.id')
                ->get(['users.id', 'users.name', 'users.email', 'users.timezone']),
        );
    }
}
