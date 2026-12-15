<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Enums\JiraStartLinkFailure;
use App\Models\JiraConnection;
use App\Models\JiraTask;
use App\Models\Task;
use App\Models\User;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use Illuminate\Database\Eloquent\Builder;

class ResolveJiraStartTask
{
    public function __construct(
        private readonly SyncLinkedJiraTasks $syncLinkedJiraTasks,
        private readonly ImportJiraIssueByKey $importJiraIssueByKey,
    ) {}

    /**
     * The task the member can track for this Jira issue, created first when Chronos has none yet: from the synced issue,
     * or else from the issue fetched from Jira. Otherwise why there is none.
     */
    public function handle(User $user, string $issueKey): Task | JiraStartLinkFailure
    {
        $task = $this->trackableTask($user, $issueKey);

        if ($task instanceof Task) {
            return $task;
        }

        if (!$this->offeredTaskExists($issueKey)) {
            $created = $this->createTask($issueKey);

            if ($created instanceof JiraStartLinkFailure) {
                return $created;
            }

            $task = $this->trackableTask($user, $issueKey);

            if ($task instanceof Task) {
                return $task;
            }
        }

        return $this->offeredTaskExists($issueKey) ? JiraStartLinkFailure::NotMember : JiraStartLinkFailure::NotFound;
    }

    /** Gives the issue its task, from the synced issue when there is one Chronos can track, or from Jira when the issue was never synced. */
    private function createTask(string $issueKey): ?JiraStartLinkFailure
    {
        $connection = JiraConnection::query()->first();

        if (!$connection instanceof JiraConnection) {
            return JiraStartLinkFailure::JiraUnavailable;
        }

        $jiraTaskId = JiraTask::query()
            ->where('key', $issueKey)
            ->whereNull('completed_at')
            ->where('is_epic', false)
            ->whereHas('jiraProject', fn(Builder $query) => $query->whereNotNull('project_id'))
            ->value('id');

        if (is_int($jiraTaskId)) {
            $this->syncLinkedJiraTasks->handle($connection, null, [$jiraTaskId]);

            return null;
        }

        // A synced issue Chronos cannot track (done, an epic, an unlinked Jira project) is not asked from Jira again.
        if (JiraTask::query()->where('key', $issueKey)->exists()) {
            return null;
        }

        try {
            $this->importJiraIssueByKey->handle($connection, $issueKey);
        } catch (JiraConnectionFailed) {
            return JiraStartLinkFailure::JiraUnavailable;
        }

        return null;
    }

    /** Whether the issue has a task anyone could track, in a project that is not archived. */
    private function offeredTaskExists(string $issueKey): bool
    {
        return Task::query()
            ->offered()
            ->where('tasks.is_from_jira', true)
            ->where('tasks.jira_issue_key', $issueKey)
            ->whereHas('project', fn(Builder $query) => $query->whereNull('archived_at'))
            ->exists();
    }

    private function trackableTask(User $user, string $issueKey): ?Task
    {
        return Task::query()
            ->inLiveProjectsForMember($user->id)
            ->where('tasks.is_from_jira', true)
            ->where('tasks.jira_issue_key', $issueKey)
            ->first();
    }
}
