<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Project;
use App\Models\Task;
use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Data\JiraSprint;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncProjectJiraTasks
{
    private const int COMPLETED_LOOKBACK_DAYS = 90;

    private const int SYNC_OVERLAP_DAYS = 1;

    public function __construct(
        private readonly JiraService $jira,
        private readonly RefreshJiraAccessToken $refreshJiraAccessToken,
        private readonly StoreJiraIssues $storeJiraIssues,
        private readonly ResolveJiraSprints $resolveJiraSprints,
    ) {}

    /**
     * Syncs only the Jira projects linked to the project: it never lists, creates or removes Jira projects
     * and never touches the connection's last sync time.
     */
    public function handle(JiraConnection $connection, Project $project): void
    {
        $jiraProjects = JiraProject::query()
            ->where('organization_id', $connection->organization_id)
            ->where('jira_connection_id', $connection->id)
            ->where('project_id', $project->id)
            ->get(['id', 'jira_id', 'last_synced_at']);

        if ($jiraProjects->isEmpty()) {
            // Nothing to sync (the project was unlinked meanwhile): release the lock without claiming a success.
            $connection->update(['sync_status' => JiraSyncStatus::Idle]);

            return;
        }

        try {
            $fetchStartedAt = now();
            $accessToken    = $this->refreshJiraAccessToken->handle($connection);
            $fieldIds       = $this->jira->fetchFieldIds($connection->cloud_id, $accessToken);
            $since          = $this->completedSince($jiraProjects);
            $issues         = [];

            foreach ($jiraProjects as $jiraProject) {
                array_push($issues, ...$this->jira->fetchIssues($connection->cloud_id, $accessToken, $jiraProject->jira_id, $fieldIds, $since));
            }

            $fetchedIds   = array_flip(array_column($issues, 'id'));
            $candidateIds = Task::query()
                ->where('tasks.organization_id', $connection->organization_id)
                ->where('tasks.project_id', $project->id)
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

            $sprints = $this->resolveJiraSprints->handle($connection, $accessToken, $fieldIds, $issues, $jiraProjects->pluck('id')->map(intval(...))->values()->all());
        } catch (JiraConnectionFailed $exception) {
            Log::warning('Jira project sync failed', [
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

        DB::transaction(fn() => $this->write($connection->id, $jiraProjects->pluck('id', 'jira_id'), $issues, $doneIds, $sprints, $fetchStartedAt));
    }

    /**
     * Closed issues are fetched back to the oldest successful sync of the projects, so no gap between syncs loses any.
     *
     * @param Collection<int, JiraProject> $jiraProjects
     */
    private function completedSince(Collection $jiraProjects): CarbonImmutable
    {
        $lookback = CarbonImmutable::now()->subDays(self::COMPLETED_LOOKBACK_DAYS);

        if ($jiraProjects->contains(fn(JiraProject $jiraProject) => $jiraProject->last_synced_at === null)) {
            return $lookback;
        }

        $oldestSync = CarbonImmutable::parse($jiraProjects->min('last_synced_at'));

        return $lookback->min($oldestSync->subDays(self::SYNC_OVERLAP_DAYS));
    }

    /**
     * @param Collection<array-key, int> $jiraProjectIds local jira_projects ids keyed by Jira project id
     * @param list<JiraIssue> $issues
     * @param array<int, string> $doneIds
     * @param array<string, JiraSprint> $sprints
     */
    private function write(int $connectionId, Collection $jiraProjectIds, array $issues, array $doneIds, array $sprints, CarbonInterface $fetchStartedAt): void
    {
        $connection = JiraConnection::query()->lockForUpdate()->find($connectionId);

        if (!$connection instanceof JiraConnection) {
            return;
        }

        $this->storeJiraIssues->handle($connection, $jiraProjectIds, $issues, $doneIds, $sprints, $fetchStartedAt);

        $connection->update([
            'sync_status'     => JiraSyncStatus::Completed,
            'last_sync_error' => null,
        ]);
    }
}
