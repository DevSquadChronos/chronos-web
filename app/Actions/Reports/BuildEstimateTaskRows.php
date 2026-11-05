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
        // ponytail: loads every row in memory, fine up to ~50k tasks; stream with lazy() if exports outgrow that.
        $rows = JiraTask::query()
            ->estimateReport($query)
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
            ->selectSub(fn(Builder $sum) => JiraTask::timeEntriesOnTask($sum)->selectRaw('coalesce(sum(time_entries.tracked_seconds), 0)'), 'tracked_seconds')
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
}
