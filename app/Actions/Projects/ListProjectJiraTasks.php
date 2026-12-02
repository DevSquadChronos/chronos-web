<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Enums\JiraSprintState;
use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Jira\Support\JiraSite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

class ListProjectJiraTasks
{
    /**
     * The tabs of the Jira section of the Project page, without their rows (see ListProjectJiraTaskRows), or null
     * when the organization has not connected Jira or the project is not linked to a Jira project.
     *
     * @return array{
     *     siteUrl: string,
     *     syncStatus: string,
     *     lastSyncedAt: ?string,
     *     selectedSprintId: string,
     *     sprints: list<array<string, mixed>>
     * }|null
     */
    public function handle(Project $project, ?string $requestedSprintId): ?array
    {
        $connection = JiraConnection::query()->select(['id', 'organization_id', 'site', 'sync_status', 'updated_at'])->first();

        if (!$connection instanceof JiraConnection) {
            return null;
        }

        $linkedProjects = JiraProject::query()->where('project_id', $project->id)->get(['id', 'last_synced_at']);

        if ($linkedProjects->isEmpty()) {
            return null;
        }

        $sprints = $this->sprints($project);

        return [
            'siteUrl'          => 'https://' . JiraSite::host($connection->site),
            'syncStatus'       => $connection->hasStaleRunningSync() ? JiraSyncStatus::Idle->value : $connection->sync_status->value,
            'lastSyncedAt'     => $this->lastSyncedAt($linkedProjects),
            'selectedSprintId' => in_array($requestedSprintId, array_column($sprints, 'id'), true) ? (string) $requestedSprintId : (string) $sprints[0]['id'],
            'sprints'          => $sprints,
        ];
    }

    /**
     * The oldest sync of the linked Jira projects, so the page never claims more than was synced. Null as soon as one never synced.
     *
     * @param Collection<int, JiraProject> $linkedProjects
     */
    private function lastSyncedAt(Collection $linkedProjects): ?string
    {
        if ($linkedProjects->contains(fn(JiraProject $jiraProject) => $jiraProject->last_synced_at === null)) {
            return null;
        }

        return $linkedProjects->min('last_synced_at')?->toIso8601ZuluString();
    }

    /**
     * Active sprints, future sprints, Backlog, the last closed sprint, then the epics (which belong to no sprint).
     *
     * @return list<array<string, mixed>>
     */
    private function sprints(Project $project): array
    {
        $sprints = JiraTask::query()
            ->linkedTo($project)
            ->where('jira_tasks.is_epic', false)
            ->whereNotNull('jira_tasks.sprint_state')
            ->groupBy('jira_tasks.sprint_jira_id')
            ->selectRaw('jira_tasks.sprint_jira_id as id, max(jira_tasks.sprint_name) as name, max(jira_tasks.sprint_state) as state, max(jira_tasks.sprint_started_at) as started_at, max(jira_tasks.sprint_ended_at) as ended_at, count(*) as task_count, sum(jira_tasks.completed_at is not null) as done_count')
            ->toBase()
            ->get();

        $inState = fn(JiraSprintState $state): Collection => $sprints->filter(fn(stdClass $sprint) => $sprint->state === $state->value);

        $lastClosed = $inState(JiraSprintState::Closed)
            ->sortByDesc(fn(stdClass $sprint) => [$this->timestamp($sprint->ended_at), (int) $sprint->id])
            ->take(1);

        $epics = $this->counts($project, JiraTask::EPICS_GROUP);

        return [
            ...$inState(JiraSprintState::Active)->sortByDesc(fn(stdClass $sprint) => $this->timestamp($sprint->started_at))->map($this->sprintGroup($project))->values()->all(),
            ...$inState(JiraSprintState::Future)->sortBy(fn(stdClass $sprint) => $this->timestamp($sprint->started_at))->map($this->sprintGroup($project))->values()->all(),
            $this->group($project, JiraTask::BACKLOG_GROUP, __('Backlog'), JiraTask::BACKLOG_GROUP, null, null, $this->counts($project, JiraTask::BACKLOG_GROUP)),
            ...$lastClosed->map($this->sprintGroup($project))->values()->all(),
            ...((int) $epics->task_count === 0 ? [] : [$this->group($project, JiraTask::EPICS_GROUP, __('Epics'), JiraTask::EPICS_GROUP, null, null, $epics)]),
        ];
    }

    private function sprintGroup(Project $project): callable
    {
        return fn(stdClass $sprint): array => $this->group(
            $project,
            (string) $sprint->id,
            (string) $sprint->name,
            (string) $sprint->state,
            $this->iso($sprint->started_at),
            $this->iso($sprint->ended_at),
            $sprint,
        );
    }

    private function counts(Project $project, string $groupId): stdClass
    {
        /** @var stdClass */
        return JiraTask::query()
            ->linkedTo($project)
            ->inListingGroup($groupId)
            ->selectRaw('count(*) as task_count, coalesce(sum(jira_tasks.completed_at is not null), 0) as done_count')
            ->toBase()
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function group(Project $project, string $id, string $name, string $state, ?string $startedAt, ?string $endedAt, stdClass $counts): array
    {
        $done = (int) $counts->done_count;

        return [
            'id'             => $id,
            'name'           => $name,
            'state'          => $state,
            'startedAt'      => $startedAt,
            'endedAt'        => $endedAt,
            'taskCount'      => (int) $counts->task_count,
            'openCount'      => (int) $counts->task_count - $done,
            'doneCount'      => $done,
            'trackedSeconds' => $this->trackedSeconds($project, $id),
        ];
    }

    /**
     * The time every member tracked on the tasks of the group, through the same group rule the rows use.
     */
    private function trackedSeconds(Project $project, string $groupId): int
    {
        return (int) TimeEntry::query()
            ->whereIn('time_entries.task_id', Task::query()
                ->select('tasks.id')
                ->whereIn('tasks.jira_task_id', JiraTask::query()->linkedTo($project)->inListingGroup($groupId)->select('jira_tasks.id')))
            ->sum('time_entries.tracked_seconds');
    }

    private function timestamp(mixed $value): int
    {
        return is_string($value) ? CarbonImmutable::parse($value)->getTimestamp() : 0;
    }

    private function iso(mixed $value): ?string
    {
        return is_string($value) ? CarbonImmutable::parse($value)->utc()->toIso8601ZuluString() : null;
    }
}
