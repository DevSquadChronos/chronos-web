<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Services\Jira\Data\JiraCredentials;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\Exceptions\JiraSprintImportFailed;
use App\Services\Jira\JiraService;

class FindActiveSprint
{
    public function __construct(private JiraService $jira) {}

    /**
     * @return array{id: int, name: string}
     *
     * @throws JiraSprintImportFailed
     */
    public function handle(JiraConnection $connection, ProjectJiraLink $link): array
    {
        $credentials = JiraCredentials::make($connection->site_url, $connection->email, $connection->api_token);

        try {
            $sprints = $this->jira->fetchActiveSprints($credentials, (string) $link->jira_board_id);
        } catch (JiraConnectionFailed $exception) {
            throw $this->translate($exception);
        }

        if ($sprints === []) {
            throw JiraSprintImportFailed::noActiveSprint();
        }

        $sprint = $sprints[0];

        return ['id' => (int) $sprint['id'], 'name' => (string) $sprint['name']];
    }

    private function translate(JiraConnectionFailed $exception): JiraSprintImportFailed
    {
        return $exception->field === 'api_token'
            ? JiraSprintImportFailed::invalidCredentials()
            : JiraSprintImportFailed::apiUnavailable();
    }
}
