<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Task;
use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Data\JiraProject as JiraProjectData;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncJiraProjects
{
    private const int UPSERT_CHUNK_SIZE = 500;

    public function __construct(
        private readonly JiraService $jira,
        private readonly RefreshJiraAccessToken $refreshJiraAccessToken,
        private readonly SyncLinkedJiraTasks $syncLinkedJiraTasks,
    ) {}

    public function handle(JiraConnection $connection): void
    {
        try {
            $accessToken = $this->refreshJiraAccessToken->handle($connection);
            $projects    = $this->jira->fetchProjects($connection->cloud_id, $accessToken);
            $fieldIds    = $this->jira->fetchStoryPointFieldIds($connection->cloud_id, $accessToken);
            $issues      = [];

            foreach ($projects as $project) {
                array_push($issues, ...$this->jira->fetchOpenIssues($connection->cloud_id, $accessToken, $project->id, $fieldIds));
            }

            // shortcut: issues deleted in Jira stay candidates and are re-asked each sync; track checked ids if this grows
            $candidateIds = Task::query()
                ->where('tasks.organization_id', $connection->organization_id)
                ->where('is_from_jira', true)
                ->whereNull('completed_at')
                ->whereNotNull('jira_issue_id')
                ->whereNotIn('jira_issue_id', array_column($issues, 'id'))
                ->distinct()
                ->pluck('jira_issue_id')
                ->map(strval(...))
                ->all();

            $doneIds = $this->jira->fetchDoneIssueIds($connection->cloud_id, $accessToken, $candidateIds);
        } catch (JiraConnectionFailed $exception) {
            Log::warning('Jira sync failed', [
                'organization_id' => $connection->organization_id,
                'site'            => $connection->site,
                'error'           => $exception->getMessage(),
            ]);

            $connection->update([
                'sync_status'     => JiraSyncStatus::Failed,
                'last_sync_error' => $exception->getMessage(),
            ]);

            return;
        }

        DB::transaction(fn() => $this->write($connection->id, $projects, $issues, $doneIds));
    }

    /**
     * @param list<JiraProjectData> $projects
     * @param list<JiraIssue> $issues
     * @param array<int, string> $doneIds
     */
    private function write(int $connectionId, array $projects, array $issues, array $doneIds): void
    {
        $connection = JiraConnection::query()->lockForUpdate()->find($connectionId);

        if (!$connection instanceof JiraConnection) {
            return;
        }

        $hadSuccessfulSync = $connection->last_synced_at !== null;

        $connection->jiraProjects()->update(['is_new' => false]);

        foreach (array_chunk($projects, self::UPSERT_CHUNK_SIZE) as $chunk) {
            JiraProject::query()->upsert(array_map(fn(JiraProjectData $project) => [
                'organization_id'    => $connection->organization_id,
                'jira_connection_id' => $connection->id,
                'jira_id'            => $project->id,
                'key'                => $project->key,
                'name'               => $project->name,
                'is_new'             => $hadSuccessfulSync,
            ], $chunk), ['jira_connection_id', 'jira_id'], ['key', 'name']);
        }

        $connection->jiraProjects()->whereNotIn('jira_id', array_column($projects, 'id'))->delete();

        $projectIds = $connection->jiraProjects()->pluck('id', 'jira_id');
        $tasks      = [];

        foreach ($issues as $issue) {
            if (!$projectIds->has($issue->projectId)) {
                continue;
            }

            $tasks[] = [
                'organization_id' => $connection->organization_id,
                'jira_project_id' => $projectIds->get($issue->projectId),
                'jira_id'         => $issue->id,
                'key'             => $issue->key,
                'name'            => $issue->name,
                'estimate_points' => $issue->estimatePoints,
            ];
        }

        foreach (array_chunk($tasks, self::UPSERT_CHUNK_SIZE) as $chunk) {
            JiraTask::query()->upsert($chunk, ['organization_id', 'jira_id'], ['key', 'name', 'jira_project_id', 'estimate_points']);
        }

        JiraTask::query()
            ->where('organization_id', $connection->organization_id)
            ->whereNotIn('jira_id', array_column($tasks, 'jira_id'))
            ->delete();

        Task::query()
            ->where('tasks.organization_id', $connection->organization_id)
            ->where('is_from_jira', true)
            ->whereIn('jira_issue_id', $doneIds)
            ->whereNull('completed_at')
            ->update(['completed_at' => now()]);

        $this->syncLinkedJiraTasks->handle($connection);

        $connection->update([
            'sync_status'     => JiraSyncStatus::Completed,
            'last_synced_at'  => now(),
            'last_sync_error' => null,
        ]);
    }
}
