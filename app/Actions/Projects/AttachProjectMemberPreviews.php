<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttachProjectMemberPreviews
{
    /** @param array<int, Project> $projects */
    public function handle(array $projects, int $previewLimit = 5): void
    {
        $projectIds = collect($projects)->pluck('id');

        if ($projectIds->isEmpty()) {
            return;
        }

        /** @var Collection<int, Collection<int, object{project_id: int, user_id: int}>> $membersByProject */
        $membersByProject = DB::query()
            ->select(['project_id', 'user_id'])
            ->fromSub(
                fn(QueryBuilder $query) => $query
                    ->from('project_user')
                    ->select('project_id', 'user_id')
                    ->selectRaw('row_number() over (partition by project_id order by created_at, id) as rn')
                    ->whereIn('project_id', $projectIds),
                'ranked'
            )
            ->where('rn', '<=', $previewLimit)
            ->get()
            ->groupBy('project_id');

        $users = collect();

        if ($membersByProject->isNotEmpty()) {
            $users = User::query()
                ->select(['id', 'name', 'avatar'])
                ->whereIn('id', $membersByProject->flatMap(fn(Collection $rows) => $rows->pluck('user_id')))
                ->get()
                ->keyBy('id');
        }

        foreach ($projects as $project) {
            /** @var Collection<int, object{project_id: int, user_id: int}> $rows */
            $rows = $membersByProject->get($project->id, collect());

            $project->setAttribute(
                'members_preview',
                $rows->map(fn(object $row) => $users->get($row->user_id))
                    ->filter()
                    ->values()
            );
        }
    }
}
