<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\JiraTask;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;

class ListProjectJiraTaskRows
{
    public const int PER_PAGE = 50;

    /**
     * One page of the rows of one tab, newest Jira issue first (the row id breaks ties so pages never repeat or skip a row).
     *
     * @return Paginator<int, array{id: int, key: string, title: string, epicName: ?string, storyPoints: ?float, trackedSeconds: int}>
     */
    public function handle(Project $project, string $groupId, ?string $search): Paginator
    {
        $like = $search === null || $search === '' ? null : '%' . addcslashes($search, '%_\\') . '%';

        return JiraTask::query()
            ->linkedTo($project)
            ->inListingGroup($groupId)
            ->forProjectRows()
            ->when($like !== null, fn(Builder $query) => $query->where(fn(Builder $query) => $query
                ->where('jira_tasks.key', 'like', $like)
                ->orWhere('jira_tasks.name', 'like', $like)))
            ->orderByRaw('cast(jira_tasks.jira_id as unsigned) desc')
            ->orderByDesc('jira_tasks.id')
            ->simplePaginate(self::PER_PAGE, pageName: 'jiraPage')
            ->withQueryString()
            ->appends(['jiraSprint' => $groupId])
            ->through(fn(JiraTask $task): array => [
                'id'             => $task->id,
                'key'            => $task->key,
                'title'          => $task->name,
                'epicName'       => $task->epic_name,
                'storyPoints'    => $task->estimate_points,
                'trackedSeconds' => (int) $task->getAttribute('tracked_seconds'),
            ]);
    }
}
