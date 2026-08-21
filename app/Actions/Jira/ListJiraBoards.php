<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Exceptions\Jira\JiraConnectionFailed;
use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Support\JiraApi;
use Illuminate\Http\Client\ConnectionException;

class ListJiraBoards
{
    /**
     * @return array<int, array{id: string, name: string}>
     *
     * @throws JiraConnectionFailed
     */
    public function handle(JiraConnection $connection, ProjectJiraLink $link): array
    {
        try {
            $response = JiraApi::basicAuth($connection->email, $connection->api_token)
                ->get(JiraApi::boardsUrl($connection->site_url, $link->jira_project_key));
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable(JiraApi::siteHost($connection->site_url));
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable(JiraApi::siteHost($connection->site_url));
        }

        $values = $response->json('values');

        if (!is_array($values)) {
            return [];
        }

        return array_values(array_map(
            /** @param array<string, mixed> $board */
            static fn(array $board): array => [
                'id'   => (string) $board['id'],
                'name' => (string) $board['name'],
            ],
            $values,
        ));
    }
}
