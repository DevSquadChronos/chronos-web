<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Exceptions\Jira\JiraSprintImportFailed;
use App\Models\JiraConnection;
use App\Support\JiraApi;
use Illuminate\Http\Client\ConnectionException;

class FetchSprintIssues
{
    /**
     * @return array<int, array{id: string, key: string, title: string, description: ?string, assigneeEmail: ?string}>
     *
     * @throws JiraSprintImportFailed
     */
    public function handle(JiraConnection $connection, int $sprintId): array
    {
        $issues  = [];
        $startAt = 0;

        do {
            try {
                $response = JiraApi::basicAuth($connection->email, $connection->api_token)
                    ->get(JiraApi::sprintIssuesUrl($connection->site_url, (string) $sprintId, $startAt));
            } catch (ConnectionException) {
                throw JiraSprintImportFailed::apiUnavailable();
            }

            if ($response->unauthorized() || $response->forbidden()) {
                throw JiraSprintImportFailed::invalidCredentials();
            }

            if ($response->failed()) {
                throw JiraSprintImportFailed::apiUnavailable();
            }

            $page = $response->json('issues');

            if (!is_array($page)) {
                break;
            }

            foreach ($page as $issue) {
                $issues[] = $this->mapIssue($issue);
            }

            $isLast = $response->json('isLast') === true || $page === [];
            $startAt += 50;
        } while (!$isLast);

        return $issues;
    }

    /**
     * @param array<string, mixed> $issue
     *
     * @return array{id: string, key: string, title: string, description: ?string, assigneeEmail: ?string}
     */
    private function mapIssue(array $issue): array
    {
        $fields   = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
        $assignee = is_array($fields['assignee'] ?? null) ? $fields['assignee'] : null;

        return [
            'id'            => (string) $issue['id'],
            'key'           => (string) $issue['key'],
            'title'         => (string) ($fields['summary'] ?? ''),
            'description'   => $this->plainTextDescription($fields['description'] ?? null),
            'assigneeEmail' => is_string($assignee['emailAddress'] ?? null) ? $assignee['emailAddress'] : null,
        ];
    }

    private function plainTextDescription(mixed $description): ?string
    {
        if (is_string($description)) {
            return $description === '' ? null : $description;
        }

        if (!is_array($description)) {
            return null;
        }

        $lines = [];
        $this->collectText($description, $lines);

        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $node
     * @param array<int, string> $lines
     */
    private function collectText(array $node, array &$lines): void
    {
        if (is_string($node['text'] ?? null)) {
            $lines[] = $node['text'];
        }

        $children = is_array($node['content'] ?? null) ? $node['content'] : [];

        foreach ($children as $child) {
            if (is_array($child)) {
                $this->collectText($child, $lines);
            }
        }
    }
}
