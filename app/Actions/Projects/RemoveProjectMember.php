<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class RemoveProjectMember
{
    public function handle(Project $project, int $userId): void
    {
        DB::table('project_user')
            ->where('project_id', $project->id)
            ->where('user_id', $userId)
            ->delete();
    }
}
