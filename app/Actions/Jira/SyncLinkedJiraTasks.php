<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Builders\TasksBuilder;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

class SyncLinkedJiraTasks
{
    private const int UPSERT_CHUNK_SIZE = 500;

    /**
     * @param list<int>|null $jiraProjectIds reconcile only the projects linked to these Jira projects; null reconciles every linked project
     * @param list<int>|null $jiraTaskIds reconcile only these jira tasks, so one new issue gets its task without touching the rest of its project
     */
    public function handle(JiraConnection $connection, ?array $jiraProjectIds = null, ?array $jiraTaskIds = null): void
    {
        Task::query()
            ->where('tasks.organization_id', $connection->organization_id)
            ->where('tasks.is_from_jira', true)
            ->whereNotNull('tasks.jira_task_id')
            ->when($jiraProjectIds !== null, fn(TasksBuilder $query) => $query->whereIn('tasks.project_id', JiraProject::query()
                ->whereIn('id', $jiraProjectIds ?? [])
                ->whereNotNull('project_id')
                ->select('project_id')))
            ->when($jiraTaskIds !== null, fn(TasksBuilder $query) => $query->whereIn('tasks.jira_task_id', $jiraTaskIds ?? []))
            ->whereNotExists(fn(Builder $query) => $query
                ->selectRaw('1')
                ->from('jira_tasks')
                ->join('jira_projects', 'jira_projects.id', '=', 'jira_tasks.jira_project_id')
                ->whereColumn('jira_tasks.id', 'tasks.jira_task_id')
                ->whereColumn('jira_projects.project_id', 'tasks.project_id'))
            ->update(['jira_task_id' => null]);

        // shortcut: reconciles every linked project on each link change; scope to the changed Jira project if linking gets slow
        $rows = JiraTask::query()
            ->join('jira_projects', 'jira_projects.id', '=', 'jira_tasks.jira_project_id')
            ->where('jira_tasks.organization_id', $connection->organization_id)
            ->whereNotNull('jira_projects.project_id')
            ->when($jiraProjectIds !== null, fn(EloquentBuilder $query) => $query->whereIn('jira_projects.id', $jiraProjectIds ?? []))
            ->when($jiraTaskIds !== null, fn(EloquentBuilder $query) => $query->whereIn('jira_tasks.id', $jiraTaskIds ?? []))
            ->whereNull('jira_tasks.completed_at')
            ->where('jira_tasks.is_epic', false)
            ->toBase()
            ->get(['jira_tasks.id', 'jira_tasks.jira_id', 'jira_tasks.key', 'jira_tasks.name', 'jira_tasks.estimate_points', 'jira_projects.project_id', 'jira_projects.hours_per_point'])
            ->map(fn(object $row) => [
                'organization_id'  => $connection->organization_id,
                'project_id'       => $row->project_id,
                'title'            => $row->name,
                'jira_issue_id'    => $row->jira_id,
                'jira_issue_key'   => $row->key,
                'is_from_jira'     => true,
                'jira_task_id'     => $row->id,
                'completed_at'     => null,
                'story_points'     => $row->estimate_points,
                'estimate_seconds' => $this->estimateSeconds($row->estimate_points, $row->hours_per_point),
            ]);

        foreach ($rows->chunk(self::UPSERT_CHUNK_SIZE) as $chunk) {
            Task::query()->upsert($chunk->values()->all(), ['project_id', 'jira_issue_id'], ['title', 'jira_issue_key', 'is_from_jira', 'jira_task_id', 'completed_at', 'story_points', 'estimate_seconds']);
        }
    }

    private function estimateSeconds(mixed $estimatePoints, mixed $hoursPerPoint): ?int
    {
        if (!is_numeric($estimatePoints)) {
            return null;
        }

        $hours = is_numeric($hoursPerPoint) ? (float) $hoursPerPoint : (float) config('jira.hours_per_point');

        if ($hours <= 0.0) {
            return null;
        }

        return (int) round((float) $estimatePoints * $hours * 3600);
    }
}
