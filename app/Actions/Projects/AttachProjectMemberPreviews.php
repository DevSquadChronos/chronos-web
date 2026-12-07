<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Support\Collection;

class AttachProjectMemberPreviews
{
    /** @param array<int, Project> $projects */
    public function handle(array $projects): void
    {
        $projectIds = collect($projects)->pluck('id');

        if ($projectIds->isEmpty()) {
            return;
        }

        /** @var Collection<int, Collection<int, object{project_id: int, user_id: int}>> $membersByProject */
        $membersByProject = ProjectUser::query()
            ->select(['project_id', 'user_id'])
            ->whereIn('project_id', $projectIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->toBase()
            ->get()
            ->groupBy('project_id');

        $users = collect();

        if ($membersByProject->isNotEmpty()) {
            $users = User::query()
                ->select(['id', 'name', 'avatar', 'avatar_path'])
                ->whereIn('id', $membersByProject->flatMap(fn(Collection $rows) => $rows->pluck('user_id')))
                ->get()
                ->keyBy('id');
        }

        foreach ($projects as $project) {
            /** @var Collection<int, object{project_id: int, user_id: int}> $rows */
            $rows = $membersByProject->get($project->id, collect());

            $project->setAttribute(
                'members_preview',
                $rows->map(fn(object $row): ?User => $users->get($row->user_id))
                    ->filter()
                    ->values()
            );
        }
    }
}
