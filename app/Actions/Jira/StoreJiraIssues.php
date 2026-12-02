<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Task;
use App\Services\Jira\Data\JiraIssue;
use Illuminate\Support\Collection;

class StoreJiraIssues
{
    private const int UPSERT_CHUNK_SIZE = 500;

    public function __construct(private readonly SyncLinkedJiraTasks $syncLinkedJiraTasks) {}

    /**
     * Writes the issues of the given Jira projects and nothing outside them: the open tasks Jira no longer
     * returns are dropped only from those projects.
     *
     * @param Collection<array-key, int> $jiraProjectIds local jira_projects ids keyed by Jira project id
     * @param list<JiraIssue> $issues
     * @param array<int, string> $doneIds
     */
    public function handle(JiraConnection $connection, Collection $jiraProjectIds, array $issues, array $doneIds): void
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

        JiraTask::query()
            ->where('organization_id', $connection->organization_id)
            ->whereIn('jira_project_id', $jiraProjectIds->values()->all())
            ->whereNotIn('jira_id', array_column($tasks, 'jira_id'))
            ->whereNull('completed_at')
            ->delete();

        Task::query()
            ->where('tasks.organization_id', $connection->organization_id)
            ->where('is_from_jira', true)
            ->whereIn('jira_issue_id', $doneIds)
            ->whereNull('completed_at')
            ->update(['completed_at' => now()]);

        JiraProject::query()
            ->where('organization_id', $connection->organization_id)
            ->whereIn('id', $jiraProjectIds->values()->all())
            ->update(['last_synced_at' => now()]);

        $this->syncLinkedJiraTasks->handle($connection);
    }
}
