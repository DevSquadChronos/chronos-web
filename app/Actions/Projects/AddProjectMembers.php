<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class AddProjectMembers
{
    /** @param array<int, int> $userIds */
    public function handle(Project $project, array $userIds): void
    {
        $now = now();

        $rows = collect($userIds)
            ->unique()
            ->map(fn(int $userId) => [
                'organization_id' => $project->organization_id,
                'project_id'      => $project->id,
                'user_id'         => $userId,
                'created_at'      => $now,
                'updated_at'      => $now,
            ])
            ->all();

        DB::table('project_user')->insertOrIgnore($rows);
    }
}
