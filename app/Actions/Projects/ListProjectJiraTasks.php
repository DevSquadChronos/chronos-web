<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Enums\JiraSprintState;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Project;
use App\Services\Jira\Support\JiraSite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

class ListProjectJiraTasks
{
    /**
     * The tabs of the Jira section of the Project page, without their rows (see ListProjectJiraTaskRows), or null
     * when the organization has not connected Jira. A project not linked to a Jira project gets the section with no tabs.
     *
     * @return array{
     *     isLinked: bool,
     *     siteUrl: string,
     *     selectedSprintId: string,
     *     sprints: list<array<string, mixed>>
     * }|null
     */
    public function handle(Project $project, ?string $requestedSprintId): ?array
    {
        $connection = JiraConnection::query()->select(['id', 'organization_id', 'site'])->first();

        if (!$connection instanceof JiraConnection) {
            return null;
        }

        $siteUrl = 'https://' . JiraSite::host($connection->site);

        if (!JiraProject::query()->where('project_id', $project->id)->exists()) {
            return ['isLinked' => false, 'siteUrl' => $siteUrl, 'selectedSprintId' => '', 'sprints' => []];
        }

        $sprints = $this->sprints($project);

        return [
            'isLinked'         => true,
            'siteUrl'          => $siteUrl,
            'selectedSprintId' => in_array($requestedSprintId, array_column($sprints, 'id'), true) ? (string) $requestedSprintId : (string) $sprints[0]['id'],
            'sprints'          => $sprints,
        ];
    }

    /**
     * Active sprints, future sprints, Backlog, the last closed sprint, then the epics (which belong to no sprint).
     * One grouped query builds every tab.
     *
     * @return list<array<string, mixed>>
     */
    private function sprints(Project $project): array
    {
        $groups = JiraTask::query()
            ->linkedTo($project)
            ->groupByRaw(JiraTask::GROUP_KEY_SQL)
            ->selectRaw(JiraTask::GROUP_KEY_SQL . ' as id, max(jira_tasks.sprint_name) as name, max(jira_tasks.sprint_state) as state, max(jira_tasks.sprint_started_at) as started_at, max(jira_tasks.sprint_ended_at) as ended_at, count(*) as task_count')
            ->toBase()
            ->get()
            ->keyBy('id');

        $sprints = $groups->reject(fn(stdClass $group, string | int $id) => in_array((string) $id, [JiraTask::BACKLOG_GROUP, JiraTask::EPICS_GROUP], true));
        $inState = fn(JiraSprintState $state): Collection => $sprints->filter(fn(stdClass $sprint) => $sprint->state === $state->value);

        $lastClosed = $inState(JiraSprintState::Closed)
            ->sortByDesc(fn(stdClass $sprint) => [$this->timestamp($sprint->ended_at), (int) $sprint->id])
            ->take(1);

        $toGroup = fn(stdClass $sprint): array => $this->group(
            (string) $sprint->id,
            (string) $sprint->name,
            (string) $sprint->state,
            $sprint,
        );

        $empty = (object) ['task_count' => 0];

        return [
            ...$inState(JiraSprintState::Active)->sortByDesc(fn(stdClass $sprint) => $this->timestamp($sprint->started_at))->map($toGroup)->values()->all(),
            ...$inState(JiraSprintState::Future)->sortBy(fn(stdClass $sprint) => $this->timestamp($sprint->started_at))->map($toGroup)->values()->all(),
            $this->group(JiraTask::BACKLOG_GROUP, __('Backlog'), JiraTask::BACKLOG_GROUP, $groups[JiraTask::BACKLOG_GROUP] ?? $empty),
            ...$lastClosed->map($toGroup)->values()->all(),
            ...(isset($groups[JiraTask::EPICS_GROUP]) ? [$this->group(JiraTask::EPICS_GROUP, __('Epics'), JiraTask::EPICS_GROUP, $groups[JiraTask::EPICS_GROUP])] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function group(string $id, string $name, string $state, stdClass $counts): array
    {
        return [
            'id'        => $id,
            'name'      => $name,
            'state'     => $state,
            'taskCount' => (int) $counts->task_count,
        ];
    }

    private function timestamp(mixed $value): int
    {
        return is_string($value) ? CarbonImmutable::parse($value)->getTimestamp() : 0;
    }
}
