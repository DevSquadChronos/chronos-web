<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;

class ImportJiraIssueByKey
{
    public function __construct(
        private readonly JiraService $jira,
        private readonly StoreJiraIssues $storeJiraIssues,
        private readonly SyncLinkedJiraTasks $syncLinkedJiraTasks,
    ) {}

    /**
     * Fetches one issue from Jira and, when it is open, not an epic and in a Jira project linked to a Chronos project, stores it and gives it a task.
     * Touches no other issue or task, unlike a project sync. A member waits on it, so Jira is given little time to answer.
     *
     * @throws JiraConnectionFailed
     */
    public function handle(JiraConnection $connection, string $issueKey): void
    {
        $jira        = $this->jira->failingFast();
        $accessToken = new RefreshJiraAccessToken($jira)->handle($connection);
        $fieldIds    = $jira->fetchFieldIds($connection->cloud_id, $accessToken);
        $issue       = $jira->fetchIssueByKey($connection->cloud_id, $accessToken, $issueKey, $fieldIds);

        if ($issue === null || $issue->completedAt !== null || $issue->isEpic) {
            return;
        }

        $jiraProjectId = JiraProject::query()
            ->where('jira_id', $issue->projectId)
            ->whereNotNull('project_id')
            ->value('id');

        if (!is_int($jiraProjectId)) {
            return;
        }

        $this->storeJiraIssues->upsertIssues($connection, collect([$issue->projectId => $jiraProjectId]), [$issue]);

        $jiraTaskId = JiraTask::query()->where('jira_id', $issue->id)->value('id');

        if (is_int($jiraTaskId)) {
            $this->syncLinkedJiraTasks->handle($connection, null, [$jiraTaskId]);
        }
    }
}
