<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;

class RemoveProjectMember
{
    public function handle(Project $project, int $userId): void
    {
        $project->members()->detach($userId);
    }
}
