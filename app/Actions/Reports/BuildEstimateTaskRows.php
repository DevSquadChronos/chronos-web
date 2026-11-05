<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\EstimateTaskDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\JiraTask;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

class BuildEstimateTaskRows
{
    /**
     * @return Collection<int, EstimateTaskDTO>
     */
    public function handle(ReportQueryDTO $query): Collection
    {
        $projectIds      = $query->projectIds ?? $query->visibleProjectIds;
        $filtersByPeople = $query->roleSlugs !== null || $query->selectedPeopleIds !== [];

        $rows = JiraTask::query()
            ->completedBetween($query->window->from, $query->window->to)
            ->join('jira_projects', 'jira_projects.id', '=', 'jira_tasks.jira_project_id')
            ->join('projects', 'projects.id', '=', 'jira_projects.project_id')
            ->where('jira_projects.organization_id', tenant()?->getTenantKey())
            ->when($projectIds !== null, fn($builder) => $builder->whereIn('jira_projects.project_id', $projectIds ?? []))
            ->when($filtersByPeople, fn($builder) => $builder->whereExists(fn(Builder $exists) => $this->entriesOnTask($exists)
                ->whereIn('time_entries.user_id', $query->peopleIds)))
            ->select([
                'jira_tasks.key',
                'jira_tasks.name',
                'jira_projects.project_id',
                'projects.name as project_name',
                'jira_tasks.estimate_points',
                'jira_tasks.sprint_jira_id',
                'jira_tasks.sprint_name',
                'jira_tasks.sprint_started_at',
                'jira_tasks.epic_key',
                'jira_tasks.epic_name',
            ])
            ->selectSub(fn(Builder $sum) => $this->entriesOnTask($sum)->selectRaw('coalesce(sum(time_entries.tracked_seconds), 0)'), 'tracked_seconds')
            ->toBase()
            ->get();

        return $rows
            ->map(fn(object $row) => new EstimateTaskDTO(
                key: (string) $row->key,
                name: (string) $row->name,
                projectId: (int) $row->project_id,
                projectName: (string) $row->project_name,
                estimatePoints: $row->estimate_points === null ? null : (float) $row->estimate_points,
                trackedSeconds: (int) $row->tracked_seconds,
                sprintId: $row->sprint_jira_id,
                sprintName: $row->sprint_name,
                sprintStartedAt: $row->sprint_started_at,
                epicKey: $row->epic_key,
                epicName: $row->epic_name,
            ))
            ->sort(fn(EstimateTaskDTO $a, EstimateTaskDTO $b) => strnatcmp($a->key, $b->key))
            ->values();
    }

    private function entriesOnTask(Builder $query): Builder
    {
        return $query
            ->from('time_entries')
            ->join('tasks', 'tasks.id', '=', 'time_entries.task_id')
            ->whereColumn('tasks.jira_task_id', 'jira_tasks.id')
            ->whereColumn('time_entries.organization_id', 'jira_tasks.organization_id')
            ->whereNull('time_entries.deleted_at');
    }
}
