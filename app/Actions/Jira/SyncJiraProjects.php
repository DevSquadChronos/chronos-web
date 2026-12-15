<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Task;
use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Data\JiraProject as JiraProjectData;
use App\Services\Jira\Data\JiraSprint;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncJiraProjects
{
    private const int UPSERT_CHUNK_SIZE = 500;

    private const int COMPLETED_LOOKBACK_DAYS = 90;

    private const int SYNC_OVERLAP_DAYS = 1;

    public function __construct(
        private readonly JiraService $jira,
        private readonly RefreshJiraAccessToken $refreshJiraAccessToken,
        private readonly StoreJiraIssues $storeJiraIssues,
        private readonly ResolveJiraSprints $resolveJiraSprints,
    ) {}

    public function handle(JiraConnection $connection): void
    {
        try {
            $fetchStartedAt = now();
            $accessToken    = $this->refreshJiraAccessToken->handle($connection);
            $projects       = $this->jira->fetchProjects($connection->cloud_id, $accessToken);
            $fieldIds       = $this->jira->fetchFieldIds($connection->cloud_id, $accessToken);
            $since          = $this->completedSince($connection);
            $issues         = [];

            foreach ($projects as $project) {
                array_push($issues, ...$this->jira->fetchIssues($connection->cloud_id, $accessToken, $project->id, $fieldIds, $since));
            }

            // shortcut: issues deleted in Jira stay candidates and are re-asked each sync; track checked ids if this grows
            $fetchedIds   = array_flip(array_column($issues, 'id'));
            $candidateIds = Task::query()
                ->where('tasks.organization_id', $connection->organization_id)
                ->where('is_from_jira', true)
                ->whereNull('completed_at')
                ->whereNotNull('jira_issue_id')
                ->distinct()
                ->pluck('jira_issue_id')
                ->map(strval(...))
                ->reject(fn(string $jiraIssueId): bool => isset($fetchedIds[$jiraIssueId]))
                ->values()
                ->all();

            $doneIds = [
                ...array_column(array_filter($issues, fn(JiraIssue $issue) => $issue->completedAt !== null), 'id'),
                ...$this->jira->fetchDoneIssueIds($connection->cloud_id, $accessToken, $candidateIds),
            ];

            $sprints = $this->resolveJiraSprints->handle($connection, $accessToken, $fieldIds, $issues, $connection->jiraProjects()->pluck('id')->map(intval(...))->values()->all());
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

        DB::transaction(fn() => $this->write($connection->id, $projects, $issues, $doneIds, $sprints, $fetchStartedAt));
    }

    /**
     * Closed issues are fetched back to the last successful sync, so no gap between syncs loses any.
     */
    private function completedSince(JiraConnection $connection): CarbonImmutable
    {
        $lookback = CarbonImmutable::now()->subDays(self::COMPLETED_LOOKBACK_DAYS);

        return $connection->last_synced_at === null
            ? $lookback
            : $lookback->min(CarbonImmutable::parse($connection->last_synced_at)->subDays(self::SYNC_OVERLAP_DAYS));
    }

    /**
     * @param list<JiraProjectData> $projects
     * @param list<JiraIssue> $issues
     * @param array<int, string> $doneIds
     * @param array<string, JiraSprint> $sprints
     */
    private function write(int $connectionId, array $projects, array $issues, array $doneIds, array $sprints, CarbonInterface $fetchStartedAt): void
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

        $this->storeJiraIssues->handle($connection, $connection->jiraProjects()->pluck('id', 'jira_id'), $issues, $doneIds, $sprints, $fetchStartedAt);

        $connection->update([
            'sync_status'     => JiraSyncStatus::Completed,
            'last_synced_at'  => now(),
            'last_sync_error' => null,
        ]);
    }
}
