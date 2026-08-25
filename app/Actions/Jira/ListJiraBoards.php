<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Services\Jira\Data\JiraBoard;
use App\Services\Jira\Data\JiraCredentials;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;

class ListJiraBoards
{
    public function __construct(private JiraService $jira) {}

    /**
     * @return array<int, JiraBoard>
     *
     * @throws JiraConnectionFailed
     */
    public function handle(JiraConnection $connection, ProjectJiraLink $link): array
    {
        $credentials = JiraCredentials::make($connection->site_url, $connection->email, $connection->api_token);

        return $this->jira->fetchBoards($credentials, $link->jira_project_key);
    }
}
