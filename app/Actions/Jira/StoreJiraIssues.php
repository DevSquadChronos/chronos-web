<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Task;
use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Data\JiraSprint;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class StoreJiraIssues
{
    private const int UPSERT_CHUNK_SIZE = 500;

    private const int ID_CHUNK_SIZE = 1000;

    public function __construct(private readonly SyncLinkedJiraTasks $syncLinkedJiraTasks) {}

    /**
     * Writes the issues of the given Jira projects and nothing outside them: the open tasks Jira no longer
     * returns are dropped only from those projects. A row stored after the fetch started (an issue imported by
     * a start link meanwhile) is kept, since the fetched list could not include it.
     *
     * @param Collection<array-key, int> $jiraProjectIds local jira_projects ids keyed by Jira project id
     * @param list<JiraIssue> $issues
     * @param array<int, string> $doneIds
     * @param array<string, JiraSprint> $sprints the current state of the sprints, which also reaches the stored tasks that were not fetched
     */
    public function handle(JiraConnection $connection, Collection $jiraProjectIds, array $issues, array $doneIds, array $sprints, CarbonInterface $fetchStartedAt): void
    {
        $localProjectIds = array_values($jiraProjectIds->all());
        $tasks           = $this->upsertIssues($connection, $jiraProjectIds, $issues);

        foreach ($sprints as $sprint) {
            JiraTask::query()
                ->where('organization_id', $connection->organization_id)
                ->whereIn('jira_project_id', $localProjectIds)
                ->where('sprint_jira_id', $sprint->id)
                ->where('sprint_state', '!=', $sprint->state->value)
                ->update([
                    'sprint_name'       => $sprint->name,
                    'sprint_started_at' => $sprint->startedAt,
                    'sprint_state'      => $sprint->state->value,
                    'sprint_ended_at'   => $sprint->endedAt,
                ]);
        }

        // Compared in PHP and deleted by id in chunks: a NOT IN over thousands of ids can exceed the prepared statement placeholder limit.
        $fetchedIds  = array_flip(array_column($tasks, 'jira_id'));
        $vanishedIds = JiraTask::query()
            ->where('organization_id', $connection->organization_id)
            ->whereIn('jira_project_id', $localProjectIds)
            ->whereNull('completed_at')
            ->where('created_at', '<=', $fetchStartedAt)
            ->pluck('id', 'jira_id')
            ->reject(fn(int $id, int | string $jiraId): bool => isset($fetchedIds[$jiraId]))
            ->values();

        foreach ($vanishedIds->chunk(self::ID_CHUNK_SIZE) as $chunk) {
            JiraTask::query()
                ->where('organization_id', $connection->organization_id)
                ->whereKey($chunk->all())
                ->delete();
        }

        foreach (array_chunk($doneIds, self::ID_CHUNK_SIZE) as $chunk) {
            Task::query()
                ->where('tasks.organization_id', $connection->organization_id)
                ->where('is_from_jira', true)
                ->whereIn('jira_issue_id', $chunk)
                ->whereNull('completed_at')
                ->update(['completed_at' => now()]);
        }

        JiraProject::query()
            ->where('organization_id', $connection->organization_id)
            ->whereIn('id', $localProjectIds)
            ->update(['last_synced_at' => now()]);

        $this->syncLinkedJiraTasks->handle($connection, $localProjectIds);
    }

    /**
     * Writes the issues that belong to the given Jira projects and touches no other row, unlike handle(), which also drops what Jira no longer returns.
     *
     * @param Collection<array-key, int> $jiraProjectIds local jira_projects ids keyed by Jira project id
     * @param list<JiraIssue> $issues
     * @return list<array<string, mixed>> the rows written
     */
    public function upsertIssues(JiraConnection $connection, Collection $jiraProjectIds, array $issues): array
    {
        $tasks = [];

        foreach ($issues as $issue) {
            if (!$jiraProjectIds->has($issue->projectId)) {
                continue;
            }

            $tasks[] = [
                'organization_id'   => $connection->organization_id,
                'jira_project_id'   => $jiraProjectIds->get($issue->projectId),
                'jira_id'           => $issue->id,
                'key'               => $issue->key,
                'name'              => $issue->name,
                'issue_type'        => $issue->issueType,
                'is_epic'           => $issue->isEpic,
                'estimate_points'   => $issue->estimatePoints,
                'completed_at'      => $issue->completedAt,
                'sprint_jira_id'    => $issue->sprint?->id,
                'sprint_name'       => $issue->sprint?->name,
                'sprint_started_at' => $issue->sprint?->startedAt,
                'sprint_state'      => $issue->sprint?->state->value,
                'sprint_ended_at'   => $issue->sprint?->endedAt,
                'epic_key'          => $issue->epicKey,
                'epic_name'         => $issue->epicName,
            ];
        }

        foreach (array_chunk($tasks, self::UPSERT_CHUNK_SIZE) as $chunk) {
            JiraTask::query()->upsert($chunk, ['organization_id', 'jira_id'], ['key', 'name', 'issue_type', 'is_epic', 'jira_project_id', 'estimate_points', 'completed_at', 'sprint_jira_id', 'sprint_name', 'sprint_started_at', 'sprint_state', 'sprint_ended_at', 'epic_key', 'epic_name']);
        }

        return $tasks;
    }
}
