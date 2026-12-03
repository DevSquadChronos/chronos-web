<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Enums\JiraSprintState;
use App\Models\JiraConnection;
use App\Models\JiraTask;
use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Data\JiraSprint;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;

class ResolveJiraSprints
{
    public function __construct(private readonly JiraService $jira) {}

    /**
     * The current state of every sprint the stored tasks of the Jira projects can show. A sprint that closed after its
     * done issues left the sync window is no longer in the fetched issues, so it is asked from Jira directly.
     *
     * @param array{storyPoints: list<string>, sprints: list<string>} $fieldIds
     * @param list<JiraIssue> $issues
     * @param array<int, int> $jiraProjectIds local jira_projects ids
     * @return array<string, JiraSprint> keyed by Jira sprint id
     *
     * @throws JiraConnectionFailed
     */
    public function handle(JiraConnection $connection, string $accessToken, array $fieldIds, array $issues, array $jiraProjectIds): array
    {
        $sprints = [];

        foreach ($issues as $issue) {
            if ($issue->sprint instanceof JiraSprint) {
                $sprints[$issue->sprint->id] = $issue->sprint;
            }
        }

        $unconfirmedSprintIds = JiraTask::query()
            ->where('organization_id', $connection->organization_id)
            ->whereIn('jira_project_id', $jiraProjectIds)
            ->whereIn('sprint_state', [JiraSprintState::Active, JiraSprintState::Future])
            ->distinct()
            ->pluck('sprint_jira_id')
            ->map(strval(...))
            ->reject(fn(string $sprintId): bool => isset($sprints[$sprintId]));

        foreach ($unconfirmedSprintIds as $sprintId) {
            $sprint = $this->jira->fetchSprint($connection->cloud_id, $accessToken, $sprintId, $fieldIds);

            if ($sprint instanceof JiraSprint) {
                $sprints[$sprint->id] = $sprint;
            }
        }

        return $sprints;
    }
}
