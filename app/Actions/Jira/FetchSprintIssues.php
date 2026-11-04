<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Services\Jira\Data\JiraCredentials;
use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\Exceptions\JiraSprintImportFailed;
use App\Services\Jira\JiraService;

class FetchSprintIssues
{
    public function __construct(private JiraService $jira) {}

    /**
     * @return array<int, JiraIssue>
     *
     * @throws JiraSprintImportFailed
     */
    public function handle(JiraConnection $connection, int $sprintId, ?string $storyPointsField = null): array
    {
        $credentials = JiraCredentials::make($connection->site_url, $connection->email, $connection->api_token);
        $issues      = [];
        $startAt     = 0;

        do {
            try {
                $page = $this->jira->fetchSprintIssuesPage($credentials, (string) $sprintId, $startAt, $storyPointsField);
            } catch (JiraConnectionFailed $exception) {
                throw $exception->field === 'api_token'
                    ? JiraSprintImportFailed::invalidCredentials()
                    : JiraSprintImportFailed::apiUnavailable();
            }

            $issues = [...$issues, ...$page['issues']];
            $startAt += 50;
        } while (!$page['isLast']);

        return $issues;
    }
}
