<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Exceptions\Jira\JiraSprintImportFailed;
use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Support\JiraApi;
use Illuminate\Http\Client\ConnectionException;

class FindActiveSprint
{
    /**
     * @return array{id: int, name: string}
     *
     * @throws JiraSprintImportFailed
     */
    public function handle(JiraConnection $connection, ProjectJiraLink $link): array
    {
        try {
            $response = JiraApi::basicAuth($connection->email, $connection->api_token)
                ->get(JiraApi::activeSprintsUrl($connection->site_url, (string) $link->jira_board_id));
        } catch (ConnectionException) {
            throw JiraSprintImportFailed::apiUnavailable();
        }

        if ($response->unauthorized() || $response->forbidden()) {
            throw JiraSprintImportFailed::invalidCredentials();
        }

        if ($response->failed()) {
            throw JiraSprintImportFailed::apiUnavailable();
        }

        $values = $response->json('values');

        if (!is_array($values) || $values === []) {
            throw JiraSprintImportFailed::noActiveSprint();
        }

        /** @var array{id: int, name: string} $sprint */
        $sprint = $values[0];

        return ['id' => (int) $sprint['id'], 'name' => (string) $sprint['name']];
    }
}
